import { DrawingLayer } from "./drawingLayer";
import {
  createChart,
  CandlestickSeries,
  BarSeries,
  LineSeries,
  HistogramSeries,
  LineStyle,
  CrosshairMode,
  ColorType,
  TickMarkType,
} from "lightweight-charts";

const clock = new Intl.DateTimeFormat("ru-RU", {
  hour: "2-digit",
  minute: "2-digit",
});
const seconds = new Intl.DateTimeFormat("ru-RU", { timeStyle: "medium" });
const date = new Intl.DateTimeFormat("ru-RU", {
  month: "2-digit",
  day: "2-digit",
});
const timestamp = new Intl.DateTimeFormat("ru-RU", {
  dateStyle: "short",
  timeStyle: "medium",
});

export class TradingChart {
  constructor(host, hover, layout) {
    this.host = host;
    this.chart = createChart(host, {
      autoSize: true,
      layout: {
        background: { type: ColorType.Solid, color: "transparent" },
        fontSize: 11,
        attributionLogo: true,
        panes: { enableResize: false },
      },
      localization: {
        locale: "ru-RU",
        timeFormatter: (t) => timestamp.format(t * 1000),
      },
      rightPriceScale: {
        borderVisible: false,
        scaleMargins: { top: 0.15, bottom: 0.07 },
      },
      timeScale: {
        tickMarkFormatter(t, type) {
          const format =
            type === TickMarkType.TimeWithSeconds
              ? seconds
              : type === TickMarkType.Time
                ? clock
                : date;
          return format.format(t * 1000);
        },
        timeVisible: true,
        borderVisible: false,
        fixRightEdge: true,
        fixLeftEdge: true,
        minBarSpacing: 1,
      },
      handleScale: { axisPressedMouseMove: { price: false, time: true } },
      handleScroll: { vertTouchDrag: false },
    });
    this.scale = this.chart.timeScale();
    this.drawings = new DrawingLayer(this);
    this.layout = layout;
    this.series = [];
    this.lines = [];
    this.chart.subscribeCrosshairMove(({ time, point }) => {
      if (!this.drawing)
        hover(
          point && this.index.has(time)
            ? { ...point, index: this.index.get(time) }
            : null,
        );
    });
    this.scale.subscribeVisibleLogicalRangeChange(() => this.refresh());
    this.scale.subscribeSizeChange(() => this.refresh());
  }
  refresh() {
    cancelAnimationFrame(this.frame);
    this.frame = requestAnimationFrame(() => {
      if (!this.main) return;
      const sizes = this.chart
        .panes()
        .map((_, i) => this.chart.paneSize(i).height);
      this.layout(sizes, this.chart.paneSize().width);
    });
  }
  update({
    bars,
    kind,
    dark,
    interval,
    grid,
    magnet,
    plots,
    positions,
    key,
    precision,
  }) {
    const first = this.key !== key;
    const before = this.scale.getVisibleLogicalRange();
    const lastTime = this.bars?.at(-1).time;
    this.key = key;
    this.bars = bars;
    this.interval = interval;
    this.index = new Map(bars.map((bar, i) => [bar.time, i]));
    const mono = kind === "Монохромные свечи",
      ink = dark ? "#ddd" : "#171719";
    this.ink = ink;
    const type =
      kind === "Линия"
        ? LineSeries
        : kind === "Бары"
          ? BarSeries
          : CandlestickSeries;
    const stroke = {
      visible: grid,
      color: dark ? "#ffffff20" : "#31245024",
      style: LineStyle.LargeDashed,
    };
    this.chart.applyOptions({
      grid: { vertLines: stroke, horzLines: stroke },
      layout: { textColor: ink, panes: { separatorColor: stroke.color } },
      crosshair: { mode: magnet ? CrosshairMode.Magnet : CrosshairMode.Normal },
      timeScale: { secondsVisible: interval < 60 },
    });
    const priceFormat = { type: "price", precision, minMove: 10 ** -precision };
    const options =
      type === LineSeries
        ? { color: dark ? "#c6ff1a" : "#7252ff", lineWidth: 2 }
        : {
            upColor: mono ? "transparent" : "#55bf5a",
            downColor: mono ? ink : "#ff5656",
            borderUpColor: mono ? ink : "#55bf5a",
            borderDownColor: mono ? ink : "#ff5656",
            wickUpColor: mono ? ink : "#55bf5a",
            wickDownColor: mono ? ink : "#ff5656",
          };
    const signature = JSON.stringify([
      kind,
      plots.map((p) => [p.name, p.onPrice, p.rows.length]),
    ]);
    const rebuild = signature !== this.signature;
    for (const line of this.lines) this.main.removePriceLine(line);
    if (rebuild) {
      this.main?.detachPrimitive(this.drawings);
      for (const s of this.series.reverse()) this.chart.removeSeries(s);
      this.signature = signature;
      this.main = this.chart.addSeries(type, { ...options, priceFormat });
      this.main.attachPrimitive(this.drawings);
      this.series = [this.main];
    } else this.main.applyOptions({ ...options, priceFormat });
    this.main.setData(
      bars.map(({ time, o, h, l, c }) =>
        type === LineSeries
          ? { time, value: c }
          : { time, open: o, high: h, low: l, close: c },
      ),
    );
    this.lines = positions.map((p) =>
      this.main.createPriceLine({
        price: p.entry,
        title: "Вход",
        color: p.pnl >= 0 ? "#16a34a" : "#dc2626",
        lineWidth: 1,
        lineStyle: LineStyle.Dashed,
      }),
    );
    let pane = 0,
      slot = 1;
    for (const plot of plots) {
      const axis = plot.onPrice ? 0 : ++pane;
      for (const row of plot.rows) {
        const opts = {
          color: row.color,
          lastValueVisible: true,
          priceLineVisible: false,
          priceFormat: { type: "price", precision: 5, minMove: 0.00001 },
        };
        if (rebuild)
          this.series.push(
            this.chart.addSeries(
              row.histogram ? HistogramSeries : LineSeries,
              { ...opts, lineWidth: 2 },
              axis,
            ),
          );
        const s = this.series[slot++];
        s.applyOptions(opts);
        s.setData(
          row.values.map((value, i) => {
            const time = bars[i].time;
            if (!Number.isFinite(value)) return { time };
            return row.histogram
              ? { time, value, color: value >= 0 ? "#29bf84" : "#ff5656" }
              : { time, value };
          }),
        );
      }
    }
    if (rebuild)
      this.chart
        .panes()
        .forEach((p, i) => p.setStretchFactor(i ? 47 / pane : 53));
    if (first || !before) {
      this.scale.setVisibleLogicalRange({
        from: Math.max(0, bars.length - 48),
        to: bars.length - 1,
      });
    } else if (rebuild || lastTime !== bars.at(-1).time) {
      const shift =
        before.to < bars.length - 2 && this.index.has(lastTime)
          ? this.index.get(lastTime) - (bars.length - 1)
          : 0;
      this.scale.setVisibleLogicalRange({
        from: before.from + shift,
        to: before.to + shift,
      });
    }
    this.host.dataset.kind = kind;
    this.refresh();
  }
  zoom(out) {
    const range = this.scale.getVisibleLogicalRange();
    if (!range) return;
    const size = Math.max(
      9,
      Math.min(
        this.bars.length - 1,
        (range.to - range.from) * (out ? 1.25 : 0.8),
      ),
    );
    this.scale.setVisibleLogicalRange({
      from: Math.max(0, range.to - size),
      to: Math.max(size, range.to),
    });
  }
  timeAt(x) {
    const nearest = this.scale.coordinateToLogical(x) ?? 0;
    const center = this.scale.logicalToCoordinate(nearest) ?? x;
    const i = nearest + (x - center) / this.scale.options().barSpacing;
    const j = Math.max(0, Math.min(this.bars.length - 1, Math.floor(i)));
    const start = this.bars[j].time;
    return (
      start +
      (i - j) *
        (this.bars[j + 1] ? this.bars[j + 1].time - start : this.interval)
    );
  }
  x(time) {
    let j = 0,
      right = this.bars.length;
    while (right - j > 1) {
      const mid = (j + right) >> 1;
      if (this.bars[mid].time <= time) j = mid;
      else right = mid;
    }
    const start = this.bars[j].time;
    const span = this.bars[j + 1]
      ? this.bars[j + 1].time - start
      : this.interval;
    const center = this.scale.logicalToCoordinate(j);
    if (center === null) return null;
    return center + ((time - start) / span) * this.scale.options().barSpacing;
  }
  destroy() {
    this.chart.remove();
    cancelAnimationFrame(this.frame);
  }
}
