'use strict';

/*
 * .lphp in VS Code (L4 proof of concept, criterion 7).
 *
 * The .lphp is compiled (as you type, unsaved text included) into the
 * sibling .php — the file the project already loads (autoload option a).
 * Completion, go to definition, references, hover and signature help ask
 * the PHP language server (Intelephense, Phpactor…) about that .php at the
 * mapped position, and the results come back to the .lphp. Lines are the
 * same in both files; map.js converts the columns both ways. Diagnostics
 * of the generated .php are shown on the .lphp.
 */

const vscode = require('vscode');
const cp = require('child_process');
const fs = require('fs');
const path = require('path');
const { lineMap } = require('./map');

const MARKER = '/* @lphp ';
const pending = new Map();      // lphp uri → Promise (compilation in flight)
let diagnostics;          // errors of the generated .php, mapped to the .lphp
let compileErrors;        // errors of the compilation itself
let output;

function activate(context) {
    output = vscode.window.createOutputChannel('Luany .lphp');
    diagnostics = vscode.languages.createDiagnosticCollection('lphp');
    compileErrors = vscode.languages.createDiagnosticCollection('lphp-compile');
    context.subscriptions.push(output, diagnostics, compileErrors);

    const selector = { language: 'lphp' };
    context.subscriptions.push(
        vscode.workspace.onDidOpenTextDocument((doc) => isLphp(doc) && compile(doc)),
        vscode.workspace.onDidChangeTextDocument((e) => isLphp(e.document) && debounce(e.document)),
        vscode.languages.onDidChangeDiagnostics((e) => e.uris.forEach(mirrorDiagnostics)),
        vscode.languages.registerCompletionItemProvider(selector, { provideCompletionItems: completion }, '$', '>', ':', '\\'),
        vscode.languages.registerDefinitionProvider(selector, { provideDefinition: (d, p) => locations('vscode.executeDefinitionProvider', d, p) }),
        vscode.languages.registerReferenceProvider(selector, { provideReferences: (d, p) => locations('vscode.executeReferenceProvider', d, p) }),
        vscode.languages.registerHoverProvider(selector, { provideHover: hover }),
        vscode.languages.registerSignatureHelpProvider(selector, { provideSignatureHelp: signature }, '(', ','),
    );
    vscode.workspace.textDocuments.filter(isLphp).forEach(compile);
    enableNesting();

    // Generated .php files stay visible (the PHP language server must index
    // them) but are marked, and saving a hand edit to one gets a warning.
    const decorations = new GeneratedDecorations();
    context.subscriptions.push(
        vscode.window.registerFileDecorationProvider(decorations),
        vscode.debug.onDidChangeBreakpoints(mirrorBreakpoints),
        vscode.workspace.onDidSaveTextDocument((doc) => isLphp(doc) && decorations.refresh(phpUriOf(doc.uri))),
        vscode.workspace.onWillSaveTextDocument((e) => {
            if (e.reason === vscode.TextDocumentSaveReason.Manual && isGenerated(e.document.uri) && !writing.has(e.document.uri.fsPath)) {
                vscode.window.showWarningMessage(
                    `${path.basename(e.document.uri.fsPath)} é gerado a partir de ${path.basename(lphpUriOf(e.document.uri).fsPath)}: as alterações perdem-se na próxima compilação. Edite o .lphp.`
                );
            }
        }),
    );
}

/**
 * Explorer: show each generated .php nested under its .lphp. Set in the
 * project's .vscode/settings.json (never in the user's global settings),
 * once, and only when the project has .lphp files. Purely visual: the
 * .php stays where PHP, Composer, the language server and Xdebug need it.
 */
async function enableNesting() {
    const files = await vscode.workspace.findFiles('**/*.lphp', '**/{vendor,node_modules}/**', 1);
    if (files.length === 0 || !vscode.workspace.workspaceFolders) return;

    const config = vscode.workspace.getConfiguration('explorer.fileNesting');
    const patterns = { ...(config.inspect('patterns').workspaceValue || {}) };
    const enabled = config.inspect('enabled').workspaceValue;
    if (enabled === true && patterns['*.lphp']) return;

    patterns['*.lphp'] = patterns['*.lphp'] || '${capture}.php';
    await config.update('enabled', true, vscode.ConfigurationTarget.Workspace);
    await config.update('patterns', patterns, vscode.ConfigurationTarget.Workspace);
    output.appendLine('[nesting] .vscode/settings.json: generated .php files are nested under their .lphp');
}

/** A .php next to a .lphp, carrying the compiler's marker. */
function isGenerated(uri) {
    if (!uri.fsPath.endsWith('.php') || !fs.existsSync(lphpUriOf(uri).fsPath)) return false;
    try {
        return fs.readFileSync(uri.fsPath, 'utf8').slice(0, 300).includes(MARKER);
    } catch (_) {
        return false;
    }
}

class GeneratedDecorations {
    constructor() {
        this.emitter = new vscode.EventEmitter();
        this.onDidChangeFileDecorations = this.emitter.event;
    }
    provideFileDecoration(uri) {
        if (!isGenerated(uri)) return undefined;
        return new vscode.FileDecoration('G', `Gerado a partir de ${path.basename(lphpUriOf(uri).fsPath)} — não editar`, new vscode.ThemeColor('luanyLphp.generatedForeground'));
    }
    refresh(uri) {
        this.emitter.fire(uri);
    }
}

const writing = new Set(); // .php files the extension itself is saving

// ── Breakpoints: one in a .lphp is mirrored on the same line of its .php ───
//
// Xdebug only knows the generated .php. Lines are identical in both files,
// so a breakpoint set in the .lphp is copied to the .php (and removed with
// it). When it is hit, the debugger shows the .php at that line.

const mirrored = new Map(); // .lphp breakpoint id → .php breakpoint

function mirrorBreakpoints(event) {
    const add = [];
    for (const bp of event.added) {
        if (!(bp instanceof vscode.SourceBreakpoint) || !bp.location.uri.fsPath.endsWith('.lphp')) continue;
        const copy = new vscode.SourceBreakpoint(
            new vscode.Location(phpUriOf(bp.location.uri), bp.location.range),
            bp.enabled, bp.condition, bp.hitCondition, bp.logMessage,
        );
        mirrored.set(bp.id, copy);
        add.push(copy);
    }
    const remove = [];
    for (const bp of event.removed) {
        const copy = mirrored.get(bp.id);
        if (copy) {
            remove.push(copy);
            mirrored.delete(bp.id);
        }
    }
    for (const bp of event.changed) {
        const copy = mirrored.get(bp.id);
        if (copy && bp instanceof vscode.SourceBreakpoint) {
            remove.push(copy);
            const fresh = new vscode.SourceBreakpoint(new vscode.Location(phpUriOf(bp.location.uri), bp.location.range), bp.enabled, bp.condition, bp.hitCondition, bp.logMessage);
            mirrored.set(bp.id, fresh);
            add.push(fresh);
        }
    }
    if (remove.length) vscode.debug.removeBreakpoints(remove);
    if (add.length) vscode.debug.addBreakpoints(add);
}

const isLphp = (doc) => doc.languageId === 'lphp' || doc.uri.fsPath.endsWith('.lphp');
const phpUriOf = (lphpUri) => vscode.Uri.file(lphpUri.fsPath.replace(/\.lphp$/, '.php'));
const lphpUriOf = (phpUri) => vscode.Uri.file(phpUri.fsPath.replace(/\.php$/, '.lphp'));

// ── Compilation ────────────────────────────────────────────────────────────

const timers = new Map();
function debounce(doc) {
    clearTimeout(timers.get(doc.uri.toString()));
    timers.set(doc.uri.toString(), setTimeout(() => compile(doc), 150));
}

function compilerCommand(doc) {
    const config = vscode.workspace.getConfiguration('luanyLphp');
    const folder = vscode.workspace.getWorkspaceFolder(doc.uri);
    const bin = config.get('compilerPath') || (folder ? path.join(folder.uri.fsPath, 'vendor', 'bin', 'lphp') : 'lphp');
    return { php: config.get('phpPath') || 'php', bin };
}

function compile(doc) {
    const key = doc.uri.toString();
    const job = new Promise((resolve) => {
        const { php, bin } = compilerCommand(doc);
        const child = cp.execFile(php, [bin, 'stdin', path.basename(doc.uri.fsPath)], { timeout: 10000 }, (error, stdout, stderr) => {
            if (error && error.code !== 2) {
                output.appendLine(`[compile] ${error.message} ${stderr}`);
                return resolve(false);
            }
            if (error) {
                // Compile error: show it on the .lphp line.
                let info = { message: stderr, line: 1 };
                try { info = JSON.parse(stderr); } catch (_) {}
                const line = Math.max(0, (info.line || 1) - 1);
                const d = new vscode.Diagnostic(doc.lineAt(Math.min(line, doc.lineCount - 1)).range, info.message, vscode.DiagnosticSeverity.Error);
                d.source = 'lphp';
                compileErrors.set(doc.uri, [d]);
                return resolve(false);
            }
            // Warnings (e.g. __destrutor is not a magic method) on success.
            let warnings = [];
            try { warnings = stderr ? (JSON.parse(stderr).warnings || []) : []; } catch (_) {}
            compileErrors.set(doc.uri, warnings.map((w) => {
                const line = Math.min(Math.max(0, w.line - 1), doc.lineCount - 1);
                const d = new vscode.Diagnostic(doc.lineAt(line).range, w.message, vscode.DiagnosticSeverity.Warning);
                d.source = 'lphp';
                return d;
            }));
            writeGenerated(doc, stdout).then(resolve, (e) => { output.appendLine(String(e)); resolve(false); });
        });
        child.stdin.end(doc.getText());
    });
    pending.set(key, job);
    return job;
}

async function writeGenerated(doc, php) {
    if (!php || !php.startsWith('<?php')) {
        output.appendLine(`[compile] empty or invalid output for ${doc.uri.fsPath} — the .php was not touched`);
        return false;
    }
    const phpUri = phpUriOf(doc.uri);
    if (fs.existsSync(phpUri.fsPath)) {
        const head = fs.readFileSync(phpUri.fsPath, 'utf8').slice(0, 300);
        if (!head.includes(MARKER)) {
            vscode.window.showWarningMessage(`${path.basename(phpUri.fsPath)} was not generated from a .lphp — it is left untouched.`);
            return false;
        }
    }
    // An open .php gets the text through the editor (the language server sees
    // it at once); otherwise the file on disk is written.
    const open = vscode.workspace.textDocuments.find((d) => d.uri.fsPath === phpUri.fsPath);
    if (open) {
        if (open.getText() !== php) {
            const edit = new vscode.WorkspaceEdit();
            edit.replace(phpUri, new vscode.Range(0, 0, open.lineCount, 0), php);
            await vscode.workspace.applyEdit(edit);
            writing.add(phpUri.fsPath);
            try { await open.save(); } finally { writing.delete(phpUri.fsPath); }
        }
    } else {
        fs.writeFileSync(phpUri.fsPath, php);
        await vscode.workspace.openTextDocument(phpUri);
    }
    return true;
}

async function ready(doc) {
    await (pending.get(doc.uri.toString()) || compile(doc));
    return vscode.workspace.openTextDocument(phpUriOf(doc.uri));
}

// ── Position mapping ───────────────────────────────────────────────────────

function toPhp(doc, phpDoc, position) {
    const line = Math.min(position.line, phpDoc.lineCount - 1);
    const m = lineMap(doc.lineAt(position.line).text, phpDoc.lineAt(line).text);
    return new vscode.Position(line, m.toGen(position.character));
}

function rangeToLphp(lphpDoc, phpDoc, range) {
    const back = (p) => {
        if (p.line >= lphpDoc.lineCount) return p;
        const m = lineMap(lphpDoc.lineAt(p.line).text, phpDoc.lineAt(p.line).text);
        return new vscode.Position(p.line, m.toSrc(p.character));
    };
    return new vscode.Range(back(range.start), back(range.end));
}

/** A location in any generated .php is moved to its .lphp. */
async function locationToLphp(uri, range) {
    if (!uri.fsPath.endsWith('.php') || !fs.existsSync(lphpUriOf(uri).fsPath)) return { uri, range };
    const head = fs.readFileSync(uri.fsPath, 'utf8').slice(0, 300);
    if (!head.includes(MARKER)) return { uri, range };
    const lphpDoc = await vscode.workspace.openTextDocument(lphpUriOf(uri));
    const phpDoc = await vscode.workspace.openTextDocument(uri);
    return { uri: lphpDoc.uri, range: rangeToLphp(lphpDoc, phpDoc, range) };
}

// ── Providers ──────────────────────────────────────────────────────────────

async function completion(doc, position, _token, context) {
    const phpDoc = await ready(doc);
    const list = await vscode.commands.executeCommand('vscode.executeCompletionItemProvider', phpDoc.uri, toPhp(doc, phpDoc, position), context.triggerCharacter);
    if (!list) return undefined;
    for (const item of list.items) {
        if (item.range instanceof vscode.Range) {
            item.range = rangeToLphp(doc, phpDoc, item.range);
        } else if (item.range) {
            item.range = { inserting: rangeToLphp(doc, phpDoc, item.range.inserting), replacing: rangeToLphp(doc, phpDoc, item.range.replacing) };
        }
    }
    return list;
}

async function locations(command, doc, position) {
    const phpDoc = await ready(doc);
    const result = await vscode.commands.executeCommand(command, phpDoc.uri, toPhp(doc, phpDoc, position));
    if (!result) return undefined;
    const mapped = [];
    for (const r of result) {
        const uri = r.targetUri || r.uri;
        const range = r.targetSelectionRange || r.targetRange || r.range;
        const loc = await locationToLphp(uri, range);
        mapped.push(new vscode.Location(loc.uri, loc.range));
    }
    return mapped;
}

async function hover(doc, position) {
    const phpDoc = await ready(doc);
    const hovers = await vscode.commands.executeCommand('vscode.executeHoverProvider', phpDoc.uri, toPhp(doc, phpDoc, position));
    if (!hovers || hovers.length === 0) return undefined;
    const h = hovers[0];
    return new vscode.Hover(h.contents, h.range ? rangeToLphp(doc, phpDoc, h.range) : undefined);
}

async function signature(doc, position, _token, context) {
    const phpDoc = await ready(doc);
    return vscode.commands.executeCommand('vscode.executeSignatureHelpProvider', phpDoc.uri, toPhp(doc, phpDoc, position), context.triggerCharacter);
}

// ── Diagnostics of the generated .php, shown on the .lphp ──────────────────

async function mirrorDiagnostics(uri) {
    if (!uri.fsPath.endsWith('.php') || !fs.existsSync(lphpUriOf(uri).fsPath)) return;
    const head = fs.readFileSync(uri.fsPath, 'utf8').slice(0, 300);
    if (!head.includes(MARKER)) return;
    const lphpDoc = await vscode.workspace.openTextDocument(lphpUriOf(uri));
    const phpDoc = await vscode.workspace.openTextDocument(uri);
    diagnostics.set(lphpDoc.uri, vscode.languages.getDiagnostics(uri).map((d) => {
        const copy = new vscode.Diagnostic(rangeToLphp(lphpDoc, phpDoc, d.range), d.message, d.severity);
        copy.source = d.source;
        copy.code = d.code;
        return copy;
    }));
}

function deactivate() {}

module.exports = { activate, deactivate };
