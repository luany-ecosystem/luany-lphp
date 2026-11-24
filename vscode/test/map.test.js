'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { lineMap } = require('../map');

const src = "    retornar novo estatico($itens) + $x->novo();";
const gen = "    return new static($itens) + $x->novo();";

test('columns after replaced words shift; identical words do not', () => {
    const m = lineMap(src, gen);
    assert.strictEqual(m.toGen(4), 4);                         // start of retornar → start of return
    assert.strictEqual(m.toGen(src.indexOf('$itens')), gen.indexOf('$itens'));
    assert.strictEqual(m.toGen(src.indexOf('->novo')), gen.indexOf('->novo'));
    assert.strictEqual(m.toGen(src.length), gen.length);
});

test('round trip for every column outside replaced words', () => {
    const m = lineMap(src, gen);
    for (const word of ['$itens', '$x', '->novo', '();']) {
        const c = src.lastIndexOf(word);
        assert.strictEqual(m.toSrc(m.toGen(c)), c, word);
    }
});

test('inside a replaced word the cursor stays inside the other word', () => {
    const m = lineMap(src, gen);
    const inRetornar = 4 + 6;                                  // "retorn|ar"
    const g = m.toGen(inRetornar);
    assert.ok(g >= 4 && g <= 4 + 'return'.length, String(g));
});

test('accents and the line-1 marker', () => {
    const m = lineMap("} senão se ($a) {", "} else if ($a) {");
    assert.strictEqual(m.toGen("} senão se (".length), "} else if (".length);

    const one = lineMap("<?php", "<?php /* @lphp {\"src\":\"x\"} — gerado */");
    assert.strictEqual(one.toGen(0), 0);
    assert.strictEqual(one.toSrc(3), 3);
});

test('identical lines map 1:1', () => {
    const m = lineMap('$a = 1;', '$a = 1;');
    for (let c = 0; c <= 7; c++) assert.strictEqual(m.toGen(c), c);
});
