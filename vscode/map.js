'use strict';

/*
 * Positions between a .lphp file and its generated .php.
 *
 * The compiler never moves a line and only replaces whole words (se → if,
 * retornar → return) or inserts the marker comment after "<?php" on line 1.
 * So each line pair is mapped by walking both strings word by word.
 * Columns are UTF-16 code units, like VS Code positions.
 */

const WORD = /[A-Za-z0-9_\u0080-￿]/;

/** Segments where the two lines differ: [{src: [start, end], gen: [start, end]}] */
function segments(src, gen) {
    const out = [];
    let i = 0;
    let j = 0;
    while (i < src.length && j < gen.length) {
        const wordStart = WORD.test(src[i]) && (i === 0 || !WORD.test(src[i - 1]))
            && WORD.test(gen[j]) && (j === 0 || !WORD.test(gen[j - 1]));
        if (wordStart) {
            let ei = i; while (ei < src.length && WORD.test(src[ei])) ei++;
            let ej = j; while (ej < gen.length && WORD.test(gen[ej])) ej++;
            if (src.slice(i, ei) !== gen.slice(j, ej)) {
                out.push({ src: [i, ei], gen: [j, ej] });
            }
            i = ei; j = ej;
            continue;
        }
        if (src[i] === gen[j]) { i++; j++; continue; }
        // The marker comment inserted on line 1: " /* @lphp … */"
        if (gen.startsWith(' /* @lphp', j)) {
            const end = gen.indexOf('*/', j);
            const ej = end === -1 ? gen.length : end + 2;
            out.push({ src: [i, i], gen: [j, ej] });
            j = ej;
            continue;
        }
        // Anything else: the files are out of sync — stop mapping this line.
        out.push({ src: [i, src.length], gen: [j, gen.length] });
        return out;
    }
    if (i < src.length || j < gen.length) {
        out.push({ src: [i, src.length], gen: [j, gen.length] });
    }
    return out;
}

function convert(column, segs, from, to) {
    let delta = 0;
    for (const s of segs) {
        const [fs, fe] = s[from];
        if (column < fs) break;
        if (column < fe || (column === fe && fe > fs && column === fs)) {
            // Inside a replaced word: same offset, clamped to the other word.
            return Math.min(s[to][0] + (column - fs), Math.max(s[to][0], s[to][1]));
        }
        delta = s[to][1] - fe;
    }
    return column + delta;
}

/** Map for one line pair. */
function lineMap(src, gen) {
    const segs = segments(src, gen);
    return {
        toGen: (column) => convert(column, segs, 'src', 'gen'),
        toSrc: (column) => convert(column, segs, 'gen', 'src'),
    };
}

module.exports = { lineMap, segments };
