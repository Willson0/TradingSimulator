export const names = [
  "ADR",
  "RSI",
  "SMA",
  "EMA",
  "Aroon Oscillator",
  "Auto Key Levels",
  "BBTrend",
  "Bollinger BandWidth",
  "Chande Kroll Stop",
  "Chandelier Exit",
  "Kaufman's Adaptive Moving Average",
  "Multi-Time Period Charts",
  "Negative Volume Index",
  "Percentage Price Oscillator",
  "Percentage Volume Oscillator",
];
const avg = (values) => values.reduce((sum, x) => sum + x, 0) / values.length;
const ratio = (a, b) => (b === 0 ? null : a / b);
const valid = Number.isFinite;
function rolling(values, n, fn) {
  return values.map((_, i) => {
    if (i < n - 1) return null;
    const part = values.slice(i - n + 1, i + 1);
    return part.every(valid) ? fn(part) : null;
  });
}
const max = (values) => Math.max(...values),
  min = (values) => Math.min(...values);
function smooth(values, n, alpha = 2 / (n + 1)) {
  let prev = null,
    seed = [];
  return values.map((value) => {
    if (!valid(value)) {
      seed = [];
      prev = null;
      return null;
    }
    if (prev === null) {
      seed.push(value);
      if (seed.length < n) return null;
      prev = avg(seed);
    } else prev += alpha * (value - prev);
    return prev;
  });
}
function bands(c, n) {
  const mid = rolling(c, n, avg);
  const width = rolling(c, n, (s) => {
    const mean = avg(s);
    return 2 * Math.sqrt(avg(s.map((x) => (x - mean) ** 2)));
  });
  return mid.map((m, i) =>
    m === null ? null : { m, l: m - width[i], u: m + width[i] },
  );
}
function ohlc(part) {
  return {
    open: part[0].o,
    high: max(part.map((b) => b.h)),
    low: min(part.map((b) => b.l)),
    close: part.at(-1).c,
  };
}
export function profile(part, rows = 64) {
  if (part.some((b) => Array.isArray(b.levels))) {
    if (!part.every((b) => b.levels?.length)) return {};
    const volume = new Map();
    for (const bar of part)
      for (const [price, size] of bar.levels) {
        if (!valid(price) || !valid(size) || size < 0) return {};
        volume.set(price, (volume.get(price) ?? 0) + size);
      }
    const prices = [...volume.keys()].sort((a, b) => a - b);
    const area = valueArea(prices.map((price) => volume.get(price)));
    return area
      ? { poc: prices[area.center], vah: prices[area.z], val: prices[area.a] }
      : {};
  }
  const { low, high } = ohlc(part);
  if (!part.every((b) => valid(b.volume) && b.volume >= 0)) return {};
  const step = (high - low) / rows;
  if (!step) return { poc: low, vah: low, val: low };
  const bins = Array(rows).fill(0);
  for (const b of part) {
    if (b.h === b.l) {
      bins[Math.min(rows - 1, Math.floor((b.l - low) / step))] += b.volume;
      continue;
    }
    for (let i = 0; i < rows; i++) {
      const overlap =
        Math.min(b.h, low + step * (i + 1)) - Math.max(b.l, low + step * i);
      if (overlap > 0) bins[i] += (b.volume * overlap) / (b.h - b.l);
    }
  }
  const area = valueArea(bins);
  if (!area) return {};
  const { center, a, z } = area;
  return {
    poc: low + (center + 0.5) * step,
    val: low + a * step,
    vah: low + (z + 1) * step,
  };
}
function valueArea(bins) {
  const target = 0.7 * bins.reduce((a, b) => a + b, 0);
  if (!target) return null;
  const center = bins.indexOf(Math.max(...bins));
  let a = center,
    z = center,
    sum = bins[center];
  while (sum < target && (a > 0 || z < bins.length - 1)) {
    if ((bins[a - 1] ?? -1) > (bins[z + 1] ?? -1)) sum += bins[--a];
    else sum += bins[++z];
  }
  return { center, a, z };
}
export function calculate(bars, name, n = 14, daily = []) {
  if (!Number.isInteger(n) || n < 2 || n > 100)
    throw RangeError("Период от 2 до 100");
  const c = bars.map((b) => b.c),
    h = bars.map((b) => b.h),
    l = bars.map((b) => b.l),
    volume = bars.map((b) => b.volume);
  const change = c.map((x, i) => (i ? x - c[i - 1] : null));
  const one = (line) => ({ [name]: line });
  switch (name) {
    case "Объём":
      return one(volume);
    case "Изменение цены, %":
      return one(bars.map((b) => ratio(100 * (b.c - b.o), b.o)));
    case "SMA":
      return one(rolling(c, n, avg));
    case "EMA":
      return one(smooth(c, n));
    case "RSI": {
      const gains = smooth(
        change.map((x) => (x === null ? null : Math.max(0, x))),
        n,
        1 / n,
      );
      const losses = smooth(
        change.map((x) => (x === null ? null : Math.max(0, -x))),
        n,
        1 / n,
      );
      return one(
        gains.map((x, i) =>
          x === null
            ? null
            : x + losses[i] === 0
              ? 50
              : (100 * x) / (x + losses[i]),
        ),
      );
    }
    case "Aroon Oscillator": {
      const up = rolling(h, n + 1, (s) => s.lastIndexOf(max(s)));
      const down = rolling(l, n + 1, (s) => s.lastIndexOf(min(s)));
      return one(
        up.map((x, i) => (x === null ? null : (100 * (x - down[i])) / n)),
      );
    }
    case "ADR": {
      const source = daily.length
        ? daily
        : bars.filter((b, i) => i && b.time - bars[i - 1].time === 86400);
      const ranges = rolling(
        source.map((b) => b.h - b.l),
        n,
        avg,
      );
      return one(
        bars.map(
          (b) => ranges[source.findLastIndex((d) => d.time <= b.time)] ?? null,
        ),
      );
    }
    case "BBTrend":
    case "Bollinger BandWidth": {
      const short = bands(c, n),
        long = bands(c, Math.round(n * 2.5));
      if (name === "Bollinger BandWidth")
        return one(
          short.map((b) => (b ? ratio(100 * (b.u - b.l), b.m) : null)),
        );
      return one(
        short.map((b, i) =>
          long[i]
            ? ratio(
                100 * (Math.abs(b.l - long[i].l) - Math.abs(b.u - long[i].u)),
                b.m,
              )
            : null,
        ),
      );
    }
    case "Chande Kroll Stop":
    case "Chandelier Exit": {
      const tr = bars.map((b, i) =>
        i
          ? Math.max(
              b.h - b.l,
              Math.abs(b.h - c[i - 1]),
              Math.abs(b.l - c[i - 1]),
            )
          : b.h - b.l,
      );
      const atr = smooth(tr, n, 1 / n),
        kroll = name === "Chande Kroll Stop",
        factor = kroll ? 1 : 3;
      const top = rolling(h, n, max).map((x, i) =>
        x === null ? null : x - factor * atr[i],
      );
      const bottom = rolling(l, n, min).map((x, i) =>
        x === null ? null : x + factor * atr[i],
      );
      return kroll
        ? { highStop: rolling(top, 9, max), lowStop: rolling(bottom, 9, min) }
        : { long: top, short: bottom };
    }
    case "Kaufman's Adaptive Moving Average": {
      let prev = null;
      const volatility = rolling(
        change.map((x) => (x === null ? null : Math.abs(x))),
        n,
        (s) => s.reduce((a, b) => a + b, 0),
      );
      return one(
        c.map((x, i) => {
          if (i < n - 1) return null;
          if (i === n - 1) return (prev = avg(c.slice(0, n)));
          const er = volatility[i] ? Math.abs(x - c[i - n]) / volatility[i] : 0;
          prev += (er * (2 / 3 - 2 / 31) + 2 / 31) ** 2 * (x - prev);
          return prev;
        }),
      );
    }
    case "Multi-Time Period Charts":
    case "Auto Key Levels": {
      const period = bars[1]?.time - bars[0]?.time || 1;
      const groups = new Map();
      const records = bars.map((b) => {
        const key = Math.floor(b.time / (period * n));
        if (!groups.has(key)) groups.set(key, []);
        const part = groups.get(key);
        part.push(b);
        return name === "Auto Key Levels"
          ? { ...ohlc(part), ...profile(part) }
          : ohlc(part);
      });
      const keys =
        name === "Auto Key Levels"
          ? ["poc", "vah", "val", "open", "high", "low", "close"]
          : ["open", "high", "low", "close"];
      return Object.fromEntries(
        keys.map((k) => [k, records.map((v) => v[k] ?? null)]),
      );
    }
    case "Negative Volume Index": {
      let value = 1000;
      return one(
        bars.map((b, i) => {
          if (!valid(b.volume) || !valid(value)) return (value = null);
          if (i && b.volume < volume[i - 1])
            value = c[i - 1] ? (value * b.c) / c[i - 1] : null;
          return value;
        }),
      );
    }
    case "Percentage Price Oscillator":
    case "Percentage Volume Oscillator": {
      const values = name === "Percentage Price Oscillator" ? c : volume;
      const fast = smooth(values, 12),
        slow = smooth(values, 26);
      const oscillator = slow.map((s, i) =>
        s === null ? null : ratio(100 * (fast[i] - s), s),
      );
      const signal = smooth(oscillator, 9);
      return {
        oscillator,
        signal,
        histogram: signal.map((s, i) =>
          s === null ? null : oscillator[i] - s,
        ),
      };
    }
    default:
      throw Error("Неизвестный индикатор");
  }
}
export function series(...args) {
  return Object.values(calculate(...args))[0];
}
