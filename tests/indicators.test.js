import test from "node:test";
import assert from "node:assert/strict";
import {
  calculate,
  series,
  profile,
  names,
} from "../resources/js/indicators.js";
const bars = (prices) =>
  prices.map((c, i) => ({
    time: i * 60,
    o: c,
    h: c + 1,
    l: c - 1,
    c,
    volume: 200 - i,
  }));
const sample = bars(Array.from({ length: 100 }, (_, i) => 10 + i));
const near = (x, y) =>
  assert.ok(Number.isFinite(x) && Math.abs(x - y) < 1e-8, x + " != " + y);
test("Wilder RSI and recursive EMA use previous closes and a full seed", () => {
  const b = bars([10, 12, 11, 13, 10, 14]);
  near(series(b, "RSI", 3)[3], 80);
  near(series(b, "RSI", 3)[4], 800 / 19);
  near(series(b, "EMA", 3)[5], 12.5);
  assert.deepEqual(series(b, "SMA", 3), [null, null, 11, 12, 34 / 3, 37 / 3]);
});
test("Aroon uses n+1 samples and last extrema; KAMA uses a full SMA seed", () => {
  near(series(sample, "Aroon Oscillator", 10)[10], 100);
  near(
    series(sample, "Kaufman's Adaptive Moving Average", 10)[10],
    14.5 + (5.5 * 4) / 9,
  );
  near(series(sample, "Negative Volume Index")[99], 10900);
});
test("BBTrend compares paired bands. BandWidth uses population deviation", () => {
  near(
    series(sample, "Bollinger BandWidth", 3)[2],
    (400 * Math.sqrt(2 / 3)) / 11,
  );
  const distance = 2 * (Math.sqrt(2) - 0.5);
  near(
    series(sample, "BBTrend", 2)[4],
    (100 * (Math.abs(1.5 + distance) - Math.abs(1.5 - distance))) / 13.5,
  );
});
test("true range includes gaps and both trailing stop series are emitted", () => {
  const result = calculate(bars([5, 15, 16]), "Chandelier Exit", 2);
  near(result.long[1], 16 - 3 * 6.5);
  near(result.short[1], 4 + 3 * 6.5);
  const stops = calculate(sample, "Chande Kroll Stop", 10);
  assert.equal(stops.highStop[16], null);
  near(stops.highStop[17], 26);
  near(stops.lowStop[17], 11);
});
test("PPO and PVO use 12/26 with a 9-period EMA signal and histogram", () => {
  for (const [name, sign, slow] of [
    ["Percentage Price Oscillator", 1, 22.5],
    ["Percentage Volume Oscillator", -1, 187.5],
  ]) {
    const result = calculate(sample, name);
    near(result.oscillator[25], (sign * 700) / slow);
    assert.equal(result.signal[32], null);
    near(
      result.signal[33],
      result.oscillator.slice(25, 34).reduce((a, b) => a + b) / 9,
    );
    near(result.histogram[35], result.oscillator[35] - result.signal[35]);
  }
});
test("ADR uses closed daily candles only", () => {
  const d = [
    { time: 0, l: 1, h: 4 },
    { time: 120, l: 1, h: 6 },
    { time: 240, l: 1, h: 10 },
  ];
  assert.deepEqual(series(sample.slice(0, 5), "ADR", 2, d), [
    null,
    null,
    4,
    4,
    7,
  ]);
});
test("volume profile and time groups do not leak future bars", () => {
  assert.deepEqual(
    profile(
      [
        { o: 1, h: 1, l: 1, c: 1, volume: 90 },
        { o: 3, h: 3, l: 3, c: 3, volume: 10 },
      ],
      2,
    ),
    { poc: 1.5, val: 1, vah: 2 },
  );
  const mt = calculate(sample, "Multi-Time Period Charts", 3);
  assert.deepEqual(mt.open.slice(0, 5), [10, 10, 10, 13, 13]);
  assert.deepEqual(mt.high.slice(0, 5), [11, 12, 13, 14, 15]);
  assert.equal(calculate(sample, "Auto Key Levels", 3).high[1], 12);
});
test("flat series and incomplete data never return NaN or Infinity", () => {
  for (const name of names)
    for (const v of Object.values(calculate(bars([1, 1, 1]), name, 2)))
      assert.ok(v.every((x) => x === null || Number.isFinite(x)));
});
test("FAST profile uses actual price levels and never invents missing volume", () => {
  const a = {
      levels: [
        [1.25, 10],
        [1.26, 30],
        [1.27, 20],
      ],
    },
    b = {
      levels: [
        [1.26, 5],
        [1.27, 10],
      ],
    };
  assert.deepEqual(profile([a, b]), { poc: 1.26, vah: 1.27, val: 1.26 });
  assert.deepEqual(profile([a, { levels: [] }]), {});
});
