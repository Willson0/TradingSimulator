<script>
import { fmt, tf, signed } from "./api";
import { markRaw } from "vue";
import { TradingChart } from "./tradingview";
import { ratios } from "./drawingLayer";
import { calculate } from "./indicators";
export default {
  props: [
    "bars",
    "precision",
    "daily",
    "studies",
    "symbol",
    "interval",
    "exchange",
    "dark",

    "kind",
    "positions",
    "user",
    "session",
  ],
  emits: ["trade", "kind", "remove"],
  data() {
    return {
      tvEnabled:
        document.querySelector("meta[name=chart-engine]")?.content ===
        "tradingview",
      tv: null,
      geometry: null,
      ratios,
      darkIcons:
        "25f9fe95f3554b97 3abf4f9a01d374c5 2f46bb5981d5d236 09088e5c446b8697 3ae2cabf8295a9bc 7abd144bf893d317 c4a53b03b4597691 a3877f9c342050c6 6d9e6abf409306cb 2158db5f1e00bfb0 2d2c6c29d3cf3191 a7d0a8aa24e87f1a".split(
          " ",
        ),
      w: 900,
      swatches: [
        "#fefffe",
        "#ebebeb",
        "#d6d6d6",
        "#c2c2c2",
        "#adadad",
        "#999999",
        "#858585",
        "#707070",
        "#5c5c5c",
        "#474747",
        "#333333",
        "#090b0f",
        "#00374a",
        "#011d57",
        "#11053b",
        "#2e063d",
        "#3c071b",
        "#5c0701",
        "#5a1c00",
        "#583300",
        "#563d00",
        "#666100",
        "#4f5504",
        "#263e0f",
        "#004d65",
        "#012f7b",
        "#1a0a52",
        "#450d59",
        "#551029",
        "#831100",
        "#7b2900",
        "#7a4a00",
        "#785800",
        "#8d8602",
        "#6f760a",
        "#38571a",
        "#016e8f",
        "#0042a9",
        "#2c0977",
        "#61187c",
        "#791a3d",
        "#b51a00",
        "#ad3e00",
        "#a96800",
        "#a67b01",
        "#c4bc00",
        "#9ba50e",
        "#4e7a27",
        "#008cb4",
        "#0056d6",
        "#371a94",
        "#7a219e",
        "#99244f",
        "#e22400",
        "#da5100",
        "#d38301",
        "#d19d01",
        "#f5ec00",
        "#c3d117",
        "#669d34",
        "#00a1d8",
        "#0061fd",
        "#4d22b2",
        "#982abc",
        "#b92d5d",
        "#ff4015",
        "#ff6a00",
        "#ffab01",
        "#fcc700",
        "#fefb41",
        "#d9ec37",
        "#76bb40",
        "#01c7fc",
        "#3a87fd",
        "#5e30eb",
        "#be38f3",
        "#e63b7a",
        "#fe6250",
        "#fe8648",
        "#feb43f",
        "#fecb3e",
        "#fff76b",
        "#e4ef65",
        "#96d35f",
        "#52d6fc",
        "#74a7ff",
        "#864ffd",
        "#d357fe",
        "#ee719e",
        "#ff8c82",
        "#fea57d",
        "#fec777",
        "#fed977",
        "#fff994",
        "#eaf28f",
        "#b1dd8b",
        "#93e3fc",
        "#a7c6ff",
        "#b18cfe",
        "#e292fe",
        "#f4a4c0",
        "#ffb5af",
        "#ffc5ab",
        "#fed9a8",
        "#fde4a8",
        "#fffbb9",
        "#f1f7b7",
        "#cde8b5",
        "#cbf0ff",
        "#d2e2fe",
        "#d8c9fe",
        "#efcafe",
        "#f9d3e0",
        "#ffdad8",
        "#ffe2d6",
        "#feecd4",
        "#fef1d5",
        "#fdfbdd",
        "#f6fadb",
        "#deeed4",
      ],
      h: 600,
      n: 48,
      hover: null,
      tool: 0,
      magnet: false,
      hidden: false,
      shapes: [],
      undoStack: [],
      gesture: null,
      note: null,
      redo: [],
      draft: null,
      settings: false,
      grid: true,
      color: "#ae51dc",
      opacity: 0,
      labels: [
        "Курсор",
        "Линия",
        "Уровни Фибоначчи",
        "Ломаная",
        "Диапазон",
        "Текст",
        "Кисть",
        "Смайлик",
        "Приблизить",
        "Магнит",
        "Видимость",
        "Удалить всё",
      ],
      icons: [
        "666b21889201126f",
        "415265e7f72a9efd",
        "d50291400ba60834",
        "fe1f929a1556fb05",
        "c98990f04586f6e9",
        "4fbf3767ddd0e462",
        "cf3996d3aaa854e5",
        "af630c6b562d2d33",
        "f98ad58d8bc665ed",
        "0dbca0a2233f2014",
        "e073922abc60d762",
        "d33d4ec07354f6b4",
      ],
      bottom: [
        "d72a709e9a5891a1",
        "44f65916c7ebc11e",
        "d8059e3454059010",
        "70d20f6a32a38d1b",
        "e765fd7ae91a1e82",
        "4d2cc0dadfb9ee63",
      ],
      actions: [
        "Приблизить",
        "Отдалить",
        "Отменить",
        "Повторить",
        "Изменить фон",
        "Тип графика",
      ],
    };
  },
  computed: {
    key() {
      return ["draw", this.user, this.session, this.symbol, this.interval].join(
        ":",
      );
    },
    visible() {
      return this.tvEnabled ? this.bars : this.bars.slice(-this.n);
    },
    last() {
      return this.bars.at(-1);
    },
    bar() {
      return this.visible[this.hover?.index] || this.last;
    },
    delta() {
      return this.bar.c - this.bar.o;
    },
    dx() {
      return this.w / this.visible.length;
    },
    height() {
      return this.panelCount ? this.h * 0.53 : this.h;
    },
    min() {
      return Math.min(...this.visible.map((v) => v.l));
    },
    max() {
      return Math.max(...this.visible.map((v) => v.h));
    },
    range() {
      return this.max - this.min || 1;
    },
    panelCount() {
      return this.studies.filter((s) => !s.overlay).length;
    },
    plots() {
      let index = 0,
        overlay = 0;
      return this.studies.map(
        ({ name, n, overlay: onPrice, points: external }, id) => {
          const lines = external
            ? { result: this.bars.map((b) => external[b.time] ?? null) }
            : calculate(this.bars, name, n, this.daily);
          const rows = Object.entries(lines).map(([label, values]) => ({
            label,
            values: this.tvEnabled ? values : values.slice(-this.n),
          }));
          const all = rows.flatMap((row) => row.values).filter(Number.isFinite);
          let min = all.length ? Math.min(...all) : 0,
            max = all.length ? Math.max(...all) : 1;
          if (name === "BBTrend" || lines.histogram || name === "Объём") {
            min = Math.min(min, 0);
            max = Math.max(max, 0);
          }
          if (min === max) {
            const pad = Math.abs(min) * 0.05 || 1;
            min -= pad;
            max += pad;
          }
          const height = onPrice
            ? this.height
            : (this.h - this.height) / this.panelCount;
          const top = onPrice ? 0 : this.height + height * index++;
          const y = (value) =>
            top +
            height *
              (0.94 - ((onPrice ? 0.81 : 0.72) * (value - min)) / (max - min));
          const accent = onPrice ? overlay++ : index - 1;
          const colors = onPrice
            ? [
                "#fa3258",
                "#5cdc13",
                "#129dff",
                "#ff7b12",
                "#ae42ff",
                "#ff4dd0",
                "#2d30ff",
              ]
            : this.dark
              ? [
                  "#00f8de",
                  "#ff6800",
                  "#9885ff",
                  "#e1b244",
                  "#43ba68",
                  "#ee6392",
                  "#649fff",
                ]
              : [
                  "#ff641c",
                  "#6435ed",
                  "#0076ff",
                  "#de3484",
                  "#43ba68",
                  "#ae39fc",
                  "#878318",
                ];
          return {
            id,
            name,
            n,
            min,
            max,
            height,
            top,
            zero: y(0),
            onPrice,
            labelTop: onPrice ? 82 + accent * 22 : top + 4,
            empty: !all.length,
            rows: rows.map((row, i) => {
              const points = this.tvEnabled
                ? []
                : row.values.map((v, j) =>
                    Number.isFinite(v)
                      ? { value: v, x: this.x(j), y: y(v) }
                      : null,
                  );
              const path = points
                .map((p, j) =>
                  p ? (points[j - 1] ? "L" : "M") + p.x + " " + p.y : "",
                )
                .join(" ");
              return {
                ...row,
                points,
                path,
                color: colors[(i + accent) % colors.length],
                histogram:
                  row.label === "histogram" ||
                  name === "BBTrend" ||
                  name === "Объём",
              };
            }),
          };
        },
      );
    },
    line() {
      return this.visible
        .map((v, i) => this.x(i) + "," + this.y(v.c))
        .join(" ");
    },
    chartInputs() {
      if (!this.tvEnabled) return null;
      return {
        key: this.key,
        bars: this.bars,
        kind: this.kind,
        grid: this.grid,
        magnet: this.magnet,
        dark: this.dark,
        interval: this.interval,
        precision: this.precision ?? 5,
        plots: this.plots,
        positions: this.positions,
      };
    },
    visibleShapes() {
      if (this.hidden) return [];
      return this.draft ? [...this.shapes, this.draft] : this.shapes;
    },
    drawings() {
      if (this.tvEnabled) return [];
      return this.visibleShapes.map((shape) => ({
        ...shape,
        p: shape.points.map(([t, v]) => [
          this.w - (0.5 + (this.last.time - t) / this.interval) * this.dx,
          this.y(v),
        ]),
      }));
    },
  },
  watch: {
    visibleShapes(next) {
      this.tv?.drawings.set(next);
    },
    chartInputs(next) {
      if (this.tv) this.tv.update(next);
    },
    tool(value) {
      if (this.tv) this.tv.drawing = !!value;
      this.hover = null;
    },
    key: {
      immediate: true,
      handler() {
        this.cancel();
        this.undoStack = [];
        this.hidden = false;
        this.shapes = JSON.parse(localStorage.getItem(this.key) || "[]");
        this.redo = [];
        this.hover = null;
      },
    },
  },
  mounted() {
    window.addEventListener("keydown", this.shortcut);
    this.observer = new ResizeObserver(([e]) => {
      this.w = e.contentRect.width;
      this.h = e.contentRect.height;
    });
    this.observer.observe(this.$refs.plot);
    if (this.tvEnabled) {
      this.tv = markRaw(
        new TradingChart(
          this.$refs.canvas,
          (point) => (this.hover = point),
          (sizes, width) => (this.geometry = { sizes, width }),
        ),
      );
      this.tv.update(this.chartInputs);
      this.tv.drawings.set(this.visibleShapes);
    }
    Object.assign(
      this,
      JSON.parse(localStorage.getItem("background:" + this.user) || "{}"),
    );
  },
  beforeUnmount() {
    window.removeEventListener("keydown", this.shortcut);
    this.tv?.destroy();
    this.observer.disconnect();
  },
  methods: {
    fmt,
    signed,
    tf,
    x(i) {
      return (i + 0.5) * this.dx;
    },
    labelPosition(plot) {
      if (!this.geometry || plot.onPrice) return plot.labelTop;
      const pane =
        1 + this.plots.slice(0, plot.id).filter((p) => !p.onPrice).length;
      return this.geometry.sizes.slice(0, pane).reduce((a, b) => a + b + 1, 4);
    },
    y(price) {
      if (this.tv && this.geometry)
        return this.tv.main.priceToCoordinate(price) ?? 0;
      return this.height * (0.94 - (0.9 * (price - this.min)) / this.range);
    },
    price(y) {
      if (this.tv) return this.tv.main.coordinateToPrice(y) ?? this.last.c;
      return this.min + ((0.94 - y / this.height) * this.range) / 0.9;
    },
    save() {
      localStorage.setItem(this.key, JSON.stringify(this.shapes));
    },
    styleSave() {
      localStorage.setItem(
        "background:" + this.user,
        JSON.stringify({
          color: this.color,
          opacity: this.opacity,
          grid: this.grid,
        }),
      );
    },
    commit(next) {
      this.undoStack = [...this.undoStack.slice(-49), this.shapes];
      this.shapes = next;
      this.redo = [];
      this.cancel();
      this.save();
    },
    cancel() {
      this.draft = null;
      this.gesture = null;
      this.note = null;
      this.hover = null;
    },
    shortcut(e) {
      if (e.key === "Escape") {
        this.cancel();
        this.choose(0);
      } else if (e.key === "Enter" && this.draft && !this.gesture)
        this.finishPath();
    },
    action(i) {
      if (i < 2) {
        if (this.tv) return this.tv.zoom(i === 1);
        this.n = Math.max(10, Math.min(120, this.n + (i ? 6 : -6)));
      }
      if (i === 2 || i === 3) {
        if (this.draft || this.note) return this.cancel();
        const from = i === 2 ? this.undoStack : this.redo,
          to = i === 2 ? this.redo : this.undoStack;
        if (!from.length) return;
        to.push(this.shapes);
        this.shapes = from.pop();
        this.hidden = false;
        this.save();
      }
      if (i === 4) this.settings = !this.settings;
      if (i === 5) this.$emit("kind");
    },
    choose(i) {
      if (i < 8) {
        if (this.tool === 3 && this.draft?.points.length > 2) this.finishPath();
        this.cancel();
        this.tool = i === this.tool ? 0 : i;
      }
      if (i === 8) this.action(0);
      if (i === 9) this.magnet = !this.magnet;
      if (i === 10) {
        this.cancel();
        this.hidden = !this.hidden;
      }
      if (i === 11) {
        this.cancel();
        if (this.shapes.length) this.commit([]);
        this.hidden = false;
      }
    },
    pointer(e) {
      const bounds = e.currentTarget.getBoundingClientRect();
      const x = Math.min(bounds.width, Math.max(0, e.clientX - bounds.left));
      const y = Math.min(
        this.geometry?.sizes[0] ?? this.height,
        Math.max(0, e.clientY - bounds.top),
      );
      const index = Math.max(
        0,
        Math.min(
          this.visible.length - 1,
          this.tv
            ? Math.round(this.tv.scale.coordinateToLogical(x) ?? 0)
            : Math.floor(x / this.dx),
        ),
      );
      const bar = this.visible[index];
      const price = this.price(y);
      let t = this.tv
        ? this.tv.timeAt(x)
        : this.last.time +
          (x / this.dx - this.visible.length + 0.5) * this.interval;
      let v = price;
      if (this.magnet) {
        t = bar.time;
        v = [bar.o, bar.h, bar.l, bar.c].reduce((a, b) =>
          Math.abs(a - price) < Math.abs(b - price) ? a : b,
        );
      }
      this.hover = {
        x: this.magnet ? (this.tv ? this.tv.x(t) : this.x(index)) : x,
        y: this.magnet ? this.y(v) : y,
        index,
      };
      return [t, v];
    },
    move(e) {
      if (this.gesture && e.pointerId !== this.gesture.id) return;
      const point = this.pointer(e);
      if (!this.draft) return;
      const points = this.draft.points;
      const g = this.gesture;
      if (g && Math.hypot(e.clientX - g.x, e.clientY - g.y) > 4) g.moved = true;
      if (
        this.tool === 6 ||
        (this.tool === 3 &&
          g?.moved &&
          !g.continued &&
          Math.hypot(e.clientX - g.lastX, e.clientY - g.lastY) > 35)
      ) {
        if (g) {
          g.lastX = e.clientX;
          g.lastY = e.clientY;
        }
        points.push(point);
      } else points[points.length - 1] = point;
      this.tv?.drawings.invalidate?.();
    },
    start(e) {
      if (
        !this.tool ||
        e.button !== 0 ||
        !e.isPrimary ||
        this.gesture ||
        this.note
      )
        return;
      const bounds = e.currentTarget.getBoundingClientRect();
      if (e.clientY - bounds.top > (this.geometry?.sizes[0] ?? this.height))
        return;
      e.preventDefault();
      const p = this.pointer(e);
      this.hidden = false;
      if (this.tool === 5) {
        this.note = { point: p, text: "", x: this.hover.x, y: this.hover.y };
        this.$nextTick(() => this.$refs.note?.focus());
        return;
      }
      if (this.tool === 7)
        return this.commit([
          ...this.shapes,
          { points: [p], text: "🙂", tool: 7 },
        ]);
      e.currentTarget.setPointerCapture(e.pointerId);
      this.gesture = {
        id: e.pointerId,
        x: e.clientX,
        y: e.clientY,
        lastX: e.clientX,
        lastY: e.clientY,
        continued: !!this.draft,
        moved: false,
      };
      if (!this.draft) this.draft = { points: [p, p], tool: this.tool };
      else this.move(e);
    },
    addNote() {
      const text = this.note.text.trim();
      if (text)
        this.commit([
          ...this.shapes,
          { points: [this.note.point], text, tool: 5 },
        ]);
    },
    finishPath() {
      if (!this.draft) return;
      const { tool, points } = this.draft;
      const fixed = tool === 3 && !this.gesture ? points.slice(0, -1) : points;
      const distinct = fixed.filter(
        ([t, v], i) => !i || t !== fixed[i - 1][0] || v !== fixed[i - 1][1],
      );
      if (distinct.length < 2) return this.cancel();
      this.commit([...this.shapes, { tool, points: distinct }]);
    },
    end(e) {
      const g = this.gesture;
      if (!g || g.id !== e.pointerId) return;
      this.move(e);
      if (this.tool === 6 || g.moved || (g.continued && this.tool !== 3)) {
        this.finishPath();
        return;
      }
      if (this.tool === 3 && g.continued) {
        const points = this.draft.points;
        const previous = points.at(-2);
        const here = points.at(-1);
        if (previous[0] === here[0] && previous[1] === here[1])
          return this.finishPath();
        points.push(here);
      }
      this.gesture = null;
    },
  },
};
</script>
<template>
  <section class="chart">
    <div
      class="paint"
      :style="{ background: color, opacity: opacity / 100 }"
    ></div>
    <div class="tools">
      <button
        v-for="(icon, i) in dark ? darkIcons : icons"
        :title="labels[i]"
        :aria-label="labels[i]"
        :aria-pressed="
          i < 8 ? tool === i : i === 9 ? magnet : i === 10 ? hidden : undefined
        "
        :class="{
          active: i === tool || (i === 9 && magnet) || (i === 10 && hidden),
        }"
        @click="choose(i)"
      >
        <img :src="'/design/' + icon + '.svg'" /><img
          v-if="i === 8"
          class="plus"
          :src="
            dark
              ? '/design/e7c683440e69c7d3.svg'
              : '/design/107f54156db6bbda.svg'
          "
        />
      </button>
    </div>
    <div class="plot" :class="{ trading: tvEnabled }" ref="plot">
      <div class="tvhost" v-if="tvEnabled" ref="canvas"></div>
      <svg
        :class="{ annotations: tvEnabled }"
        :style="
          tvEnabled
            ? {
                pointerEvents: tool ? 'auto' : 'none',
                height: geometry?.sizes[0] + 'px',
                width: geometry?.width + 'px',
              }
            : {}
        "
        width="100%"
        height="100%"
        @pointerdown="start"
        @pointermove="move"
        @pointerup="end"
        @pointerleave="hover = null"
        @pointercancel="cancel"
        @lostpointercapture="gesture && cancel()"
        @contextmenu.prevent="cancel"
        @wheel.prevent="action($event.deltaY > 0 ? 1 : 0)"
      >
        <template v-if="!tvEnabled">
          <g
            v-if="grid"
            stroke="currentColor"
            stroke-opacity=".23"
            stroke-dasharray="14 15"
          >
            <line
              v-for="i in 5"
              :x1="(w * (i - 0.34)) / 5.35"
              :x2="(w * (i - 0.34)) / 5.35"
              y1="0"
              :y2="h"
            />
            <line
              v-for="i in 4"
              :y1="(h * (i - 0.32)) / 4.5"
              :y2="(h * (i - 0.32)) / 4.5"
              x1="0"
              :x2="w"
            />
          </g>
          <template v-if="kind !== 'Линия'">
            <g
              v-for="(b, i) in visible"
              :stroke="
                kind === 'Монохромные свечи'
                  ? dark
                    ? '#ddd'
                    : '#171719'
                  : b.c >= b.o
                    ? '#55bf5a'
                    : '#ff5656'
              "
              :fill="
                kind === 'Монохромные свечи'
                  ? b.c >= b.o
                    ? 'transparent'
                    : dark
                      ? '#ddd'
                      : '#15151a'
                  : b.c >= b.o
                    ? '#55bf5a'
                    : '#ff5656'
              "
            >
              <path :d="'M' + x(i) + ' ' + y(b.h) + 'V' + y(b.l)" />
              <rect
                v-if="kind !== 'Бары'"
                :stroke="kind === 'Монохромные свечи' ? 'inherit' : 'none'"
                :x="x(i) - dx * 0.3"
                :y="y(Math.max(b.c, b.o))"
                :width="dx * 0.6"
                :height="Math.max(1, Math.abs(y(b.c) - y(b.o)))"
              />
              <path
                v-else
                :d="
                  'M' +
                  (x(i) - dx * 0.32) +
                  ' ' +
                  y(b.o) +
                  'h' +
                  dx * 0.32 +
                  ' M' +
                  x(i) +
                  ' ' +
                  y(b.c) +
                  'h' +
                  dx * 0.32
                "
              />
            </g>
          </template>
          <polyline
            v-else
            :points="line"
            fill="none"
            stroke="var(--accent)"
            stroke-width="2"
          />
          <g v-for="p in positions">
            <line
              x1="0"
              :x2="w"
              :y1="y(p.entry)"
              :y2="y(p.entry)"
              :stroke="p.pnl >= 0 ? '#16a34a' : '#dc2626'"
              stroke-dasharray="8 5"
            />
            <g
              :transform="
                'translate(' + (w - 78) + ' ' + (y(p.entry) - 10) + ')'
              "
            >
              <rect
                width="54"
                height="20"
                rx="4"
                :fill="p.pnl >= 0 ? '#16a34a' : '#dc2626'"
              />
              <text
                x="27"
                y="14"
                font-size="12"
                text-anchor="middle"
                fill="white"
              >
                Вход
              </text>
            </g>
          </g>
        </template>
        <g v-for="s in drawings" stroke="#8164fa" stroke-width="2" fill="none">
          <text
            v-if="s.text"
            :x="s.p[0][0]"
            :y="s.p[0][1]"
            stroke="none"
            fill="currentColor"
            font-size="21"
          >
            {{ s.text }}
          </text>
          <template v-else-if="s.tool === 2 || s.tool === 4">
            <g
              v-for="fraction in s.tool === 2 ? ratios : [0, 0.5, 1]"
              :transform="
                'translate(0 ' +
                (s.p[0][1] + fraction * (s.p[1][1] - s.p[0][1])) +
                ')'
              "
            >
              <line :x1="s.p[0][0]" :x2="s.p[1][0]" />
              <text :x="s.p[0][0]" y="-4" fill="currentColor" stroke="none">
                {{
                  s.tool === 2
                    ? fraction
                    : fmt(
                        s.points[0][1] +
                          fraction * (s.points[1][1] - s.points[0][1]),
                      )
                }}
              </text>
            </g>
          </template>
          <polyline v-else :points="s.p.join(' ')" />
        </g>
        <template v-if="!tvEnabled">
          <g v-for="plot in plots">
            <g
              v-if="!plot.onPrice"
              :transform="'translate(0 ' + (plot.top - height) + ')'"
            >
              <line
                x1="0"
                :x2="w"
                :y1="height"
                :y2="height"
                stroke="currentColor"
                opacity=".3"
              />
            </g>
            <template v-for="row in plot.rows" :key="row.name">
              <g v-if="row.histogram">
                <line
                  v-for="point in row.points.filter(Boolean)"
                  :x1="point.x"
                  :x2="point.x"
                  :y1="plot.zero"
                  :y2="point.y"
                  :stroke-width="dx * 0.65"
                  :stroke="point.value >= 0 ? '#29bf84' : '#ff5656'"
                />
              </g>
              <path
                v-else
                :d="row.path"
                :stroke="row.color"
                stroke-width="2"
                fill="none"
              />
            </template>
          </g>
          <path
            v-if="hover"
            :d="'M' + hover.x + ' 0V' + h + ' M0 ' + hover.y + 'H' + w"
            stroke="currentColor"
            opacity=".45"
            stroke-dasharray="5 5"
          />
        </template>
        <path
          v-if="tvEnabled && tool && hover"
          :d="'M' + hover.x + ' 0V' + h + ' M0 ' + hover.y + 'H' + w"
          fill="none"
          stroke="currentColor"
          opacity=".45"
          stroke-dasharray="5 5"
        />
      </svg>
      <form
        class="chart-note"
        v-if="note"
        @submit.prevent="addNote"
        :style="{
          left: Math.max(0, Math.min(w - 246, note.x)) + 'px',
          top: Math.max(0, Math.min(h - 58, note.y)) + 'px',
        }"
      >
        <input
          aria-label="Текст на графике"
          placeholder="Текст на графике"
          maxlength="160"
          v-model="note.text"
          ref="note"
        />
        <button
          class="primary"
          :disabled="!note.text.trim()"
          aria-label="Добавить текст"
        >
          ✓
        </button>
        <button
          type="button"
          class="soft"
          aria-label="Отменить ввод"
          @click="cancel"
        >
          ×
        </button>
      </form>
      <button
        class="finish-path soft"
        v-if="draft?.tool === 3 && draft.points.length > 2 && !gesture"
        @click="finishPath"
      >
        Завершить линию
      </button>
      <div
        v-if="positions.length"
        class="pnl"
        :style="{
          top:
            Math.max(
              80,
              Math.min(
                (geometry?.sizes[0] ?? height) - 42,
                y(positions[0].entry),
              ),
            ) + 'px',
        }"
      >
        <small>Текущий P&amp;L</small
        ><b :class="positions[0].pnl >= 0 ? 'up' : 'down'"
          >{{ signed(positions[0].pnl) }} $</b
        ><small>{{ signed(positions[0].roi) }}%</small>
      </div>
      <template v-if="!tvEnabled"
        ><span
          v-for="i in 5"
          v-show="Math.abs(y(last.c) - height * (i - 1) * 0.239) > 25"
          class="scale"
          :style="{ top: height * (i - 1) * 0.239 + 'px' }"
          >{{ fmt(price(height * (i - 1) * 0.239)) }}</span
        >
        <span class="scale tag" :style="{ top: y(last.c) + 'px' }">{{
          fmt(last.c)
        }}</span>
        <span
          v-if="hover && hover.y < height"
          class="scale tag"
          :style="{ top: hover.y + 'px' }"
          >{{ fmt(price(hover.y)) }}</span
        >
        <span
          v-if="hover"
          class="cursor-date"
          :style="{ left: Math.min(w - 55, Math.max(55, hover.x)) + 'px' }"
          >{{ new Date(bar.time * 1000).toLocaleString("ru-RU") }}</span
        >
        <div class="times">
          <span v-for="i in [0, 0.25, 0.5, 0.75, 1]">{{
            new Date(
              visible[Math.round((visible.length - 1) * i)].time * 1000,
            ).toLocaleString(
              "ru-RU",
              interval < 60
                ? { hour: "2-digit", minute: "2-digit", second: "2-digit" }
                : interval >= 86400
                  ? { month: "2-digit", day: "2-digit" }
                  : { hour: "2-digit", minute: "2-digit" },
            )
          }}</span>
        </div>
      </template>
      <div class="quotes">
        <b>{{ symbol }} &nbsp;{{ tf(interval / 60) }} &nbsp;{{ exchange }}</b>
        <b
          >ОТКР <em>{{ fmt(bar.o) }}</em> МАКС <em>{{ fmt(bar.h) }}</em> МИН
          <em>{{ fmt(bar.l) }}</em> ЗАКР <em>{{ fmt(bar.c) }}</em></b
        >
        <em :class="{ up: delta > 0 }"
          >{{ delta > 0 ? "+" : "" }}{{ fmt(delta) }} ({{
            signed((delta / bar.o) * 100)
          }}%)</em
        >
      </div>
      <div class="quick">
        <button @click="$emit('trade', 'Short')">
          {{ fmt(last.c) }}<strong>Продать</strong></button
        ><button @click="$emit('trade', 'Long')">
          {{ fmt(last.c) }}<strong>Купить</strong>
        </button>
      </div>
      <template v-for="plot in plots" :key="plot.id">
        <template v-if="!tvEnabled && !plot.empty && !plot.onPrice">
          <span
            v-for="i in plot.height < 210 ? 2 : 4"
            v-show="
              !plot.rows[0].points.at(-1) ||
              Math.abs(
                plot.rows[0].points.at(-1).y -
                  (plot.top + plot.height * (0.22 + (i - 1) * 0.24)),
              ) > 22
            "
            class="scale"
            :style="{
              top: plot.top + plot.height * (0.22 + (i - 1) * 0.24) + 'px',
            }"
            >{{
              fmt(plot.max - ((i - 1) / 3) * (plot.max - plot.min), 5)
            }}</span
          >
        </template>
        <span
          v-if="plot.rows[0].points.at(-1)"
          class="scale tag indicator-tag"
          :style="{
            color: plot.rows[0].color,
            top: plot.rows[0].points.at(-1).y + 'px',
          }"
          >{{ fmt(plot.rows[0].points.at(-1).value) }}</span
        >
        <div
          class="ind"
          :class="{ over: plot.onPrice }"
          :style="{ top: labelPosition(plot) + 'px' }"
        >
          <button @click="$emit('remove', plot.id)" title="Убрать индикатор">
            ⌄ {{ plot.name }}
          </button>
          <span v-if="plot.empty">Недостаточно данных</span>
          <span v-for="row in plot.rows" :style="{ color: row.color }"
            >{{ plot.rows.length > 1 ? row.label + " " : ""
            }}{{
              Number.isFinite(row.values[hover?.index ?? row.values.length - 1])
                ? fmt(row.values[hover?.index ?? row.values.length - 1])
                : "—"
            }}</span
          >
          <button
            class="dropStudy"
            @click="$emit('remove', plot.id)"
            title="Закрыть панель"
          >
            ×
          </button>
        </div>
      </template>
      <a
        class="tvcredit"
        v-if="tvEnabled"
        href="https://www.tradingview.com/"
        target="_blank"
        rel="noopener"
        >TradingView Lightweight Charts™ © 2026 TradingView, Inc.</a
      >
      <div class="bottom">
        <button
          v-for="(icon, i) in bottom"
          :title="actions[i]"
          @click="action(i)"
        >
          <img :src="'/design/' + icon + '.svg'" />
        </button>
      </div>
    </div>
    <div
      class="palette pop"
      v-if="settings"
      @input="styleSave"
      @change="styleSave"
    >
      <div class="row">
        <b>Изменить цвет фона</b><button @click="settings = false">×</button>
      </div>
      <div class="swatches">
        <button
          v-for="shade in swatches"
          :style="{ background: shade }"
          :class="{ chosen: color === shade }"
          @click="
            color = shade;
            opacity = opacity || 75;
            styleSave();
          "
        ></button>
      </div>
      Прозрачность {{ opacity }}%<input
        type="range"
        min="0"
        max="100"
        v-model="opacity"
      />
      <div class="row">
        <input
          type="color"
          :value="color.startsWith('#') ? color : '#8164fa'"
          @input="
            color = $event.target.value;
            styleSave();
          "
        /><label>Сетка <input type="checkbox" v-model="grid" /></label>
      </div>
    </div>
  </section>
</template>
