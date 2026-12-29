import test from 'node:test';
import assert from 'node:assert/strict';
import { buildPayBySquareString, generatePayBySquareSvg } from '../src/models/payBySquare.ts';

test('buildPayBySquareString encodes valid Slovak payment data', () => {
    const code = buildPayBySquareString({
        iban: 'SK31 1200 0000 1987 4263 7541',
        swift: 'SUBASKBX',
        holder: 'Gajdoš Gabriel - Reprezent',
        variable_symbol: '2026120001',
        amount: 42.5,
        note: 'Objednávka 2026-12-0001',
    });

    assert.equal(typeof code, 'string');
    assert.ok(code && code.length > 20);
});

test('generatePayBySquareSvg returns SVG markup and ignores zero amount or missing IBAN', async () => {
    assert.equal(await generatePayBySquareSvg(null), null);
    assert.equal(await generatePayBySquareSvg({ iban: '', amount: 10 }), null);
    assert.equal(await generatePayBySquareSvg({ iban: 'SK3112000000198742637541', amount: 0 }), null);

    const svg = await generatePayBySquareSvg({
        iban: 'SK3112000000198742637541',
        variable_symbol: '2026120001',
        amount: 19.9,
    });

    assert.equal(typeof svg, 'string');
    assert.ok(svg && svg.includes('<svg'));
});
