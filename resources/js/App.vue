<script>
import InstrumentBadge from "./InstrumentBadge.vue";
import Auth from "./Auth.vue";
import Ledger from "./Ledger.vue";
import MarketChart from "./Chart.vue";
import Indicators from "./Indicators.vue";
import { fast, api, fmt, tf, signed, date } from "./api";
export default {
  components: { InstrumentBadge, Auth, Ledger, MarketChart, Indicators },
  data() {
    return {
      fast,
      startAt: new Date(
        Date.now() - 86400000 - new Date().getTimezoneOffset() * 60000,
      )
        .toISOString()
        .slice(0, 16),
      data: null,
      guest:
        !document.querySelector("[name=authenticated]") ||
        location.pathname.startsWith("/reset/"),
      offline: !navigator.onLine,
      loading: false,
      error: "",
      retryFailed: false,
      toast: "",
      failed: false,
      busy: false,
      dark: localStorage.theme === "dark",
      panel: "",
      journal: false,
      wide: false,
      symbol: "EUR/USD",
      interval: 60,
      custom: 10,
      unit: 60,
      kind: "Свечи",
      indicator: "",
      studies: [],
      period: 14,
      q: "",
      tab: 0,
      category: "Все",
      source: "Все источники",
      scenario: "Базовый",
      capital: 10000,
      speed: 1,
      playing: false,
      side: "Long",
      size: 0.1,
      selected: null,
      scenarios: ["Базовый", "Рост", "Падение", "Волатильность"],
    };
  },
  computed: {
    marketStudies() {
      return {
        profile: Number(this.studies.some((v) => v.name === "Auto Key Levels")),
        indicator: this.studies.some((v) => v.name === "ADR")
          ? "ADR"
          : this.indicator,
      };
    },
    locked() {
      return this.fast && this.data && !this.data.preview && !this.current.done;
    },
    current() {
      return this.data.current;
    },
    last() {
      return this.data.bars.at(-1) || { c: 0 };
    },
    info() {
      return this.data.symbols[this.symbol];
    },
    change() {
      if (this.data.bars.length < 2) return 0;
      return 100 * (this.last.c / this.data.bars.at(-2).c - 1);
    },
    active() {
      return this.entries.filter((t) => !t.exit);
    },
    entries() {
      return this.rows(this.current);
    },
    all() {
      return [...this.entries, ...this.data.archive.flatMap(this.rows)];
    },
    sources() {
      return [...new Set(Object.values(this.data.symbols).map((s) => s[2]))];
    },
    matches() {
      return Object.entries(this.data.symbols).filter(
        ([key, v]) =>
          this.match(key + " " + v[0]) &&
          (this.category === "Все" || v[1] === this.category) &&
          (this.source === "Все источники" || v[2] === this.source),
      );
    },
    detail() {
      return this.all.find((t) => t.id === this.selected);
    },
    time() {
      return new Date(
        (this.current.start + this.current.tick) * 1000,
      ).toLocaleString("ru-RU", {
        day: "numeric",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
      });
    },
  },
  mounted() {
    if (!this.guest) this.load();
    window.addEventListener("offline", this.network);
    window.addEventListener("online", this.network);
    window.addEventListener("keydown", this.key);
  },
  beforeUnmount() {
    this.stopTimer();
    window.removeEventListener("offline", this.network);
    window.removeEventListener("online", this.network);
    window.removeEventListener("keydown", this.key);
  },
  methods: {
    fmt,
    tf,
    date,
    signed,
    rows(s) {
      return s.trades.map((t) => ({
        ...t,
        start: s.start,
        tick: s.tick,
        session: s.id,
      }));
    },
    key(e) {
      if (e.key === "Escape") {
        this.panel = "";
        this.wide = false;
        this.$refs.search?.blur();
      }
    },
    match(s) {
      return s.toLowerCase().includes(this.q.toLowerCase());
    },
    network() {
      this.offline = !navigator.onLine;
      if (this.offline) {
        this.stopTimer();
        this.panel = "";
      } else if (!this.guest) this.load();
    },
    applyData(data, symbol, interval) {
      this.data = data;
      this.symbol = data.symbol ?? symbol;
      this.interval = data.interval ?? interval;
      if (this.fast) {
        this.speed = data.current.speed ?? this.speed;
        if (data.current.playing && !this.playing) {
          this.playing = true;
          this.timer = setInterval(() => this.load(), 1000);
        } else if (!data.current.playing) this.stopTimer();
      }
    },
    addStudy(name, n, placement = "panel", points = null) {
      this.panel = "";
      this.indicator = name;
      this.period = n;
      if (!name) {
        this.studies = [];
        return;
      }
      const study = { name, n, overlay: placement === "overlay", points };
      if (placement === "panel") this.studies = [study];
      else if (study.overlay) {
        this.studies = [
          ...this.studies.filter(
            (v) => !v.overlay || v.name !== name || v.n !== n,
          ),
          study,
        ];
      } else
        this.studies = [
          ...this.studies.filter((v) => v.overlay),
          ...this.studies.filter((v) => !v.overlay).slice(-1),
          study,
        ];
      if (this.fast && ["ADR", "Auto Key Levels"].includes(name)) this.load();
    },
    removeStudy(i) {
      this.studies.splice(i, 1);
      this.indicator = this.studies.at(-1)?.name || "";
    },
    notify(message, failed = false) {
      this.failed = failed;
      clearTimeout(this.hide);
      this.toast = message;
      this.hide = setTimeout(() => (this.toast = ""), 3500);
    },
    async load(symbol = this.symbol, interval = this.interval) {
      if (this.busy) return;
      this.retryFailed = !!this.error;
      this.loading = true;
      this.busy = true;
      this.error = "";
      try {
        const data = await api(
          "market?" +
            new URLSearchParams({
              symbol,
              interval,
              resume: this.data ? 0 : 1,
              ...this.marketStudies,
            }),
        );
        const initial = !this.data,
          wasPlaying = this.playing;
        this.applyData(data, symbol, interval);
        if (data.current.done && (initial || wasPlaying)) this.panel = "report";
      } catch (e) {
        if (e.status === 401) this.guest = true;
        else if (this.data && [409, 422, 404].includes(e.status))
          this.notify(e.message, true);
        else {
          this.stopTimer();
          this.error = e.message;
        }
      } finally {
        this.loading = false;
        this.busy = false;
        if (this.pendingPause) {
          this.pendingPause = false;
          this.pause();
        }
      }
    },
    async act(action, fields = {}) {
      if (this.busy) return;
      this.busy = true;
      try {
        const next = await api("market", {
          ...this.marketStudies,
          action,
          symbol: this.symbol,
          interval: this.interval,
          version: this.data.version,
          ...fields,
        });
        this.applyData(next, this.symbol, this.interval);
        if (action === "open") {
          this.panel = "";
          this.notify("Позиция открыта");
        }
        if (action === "close") {
          this.notify("Сделка закрыта");
          if (this.panel === "detail") this.panel = "";
        }
        if (action === "restart") {
          this.indicator = "";
          this.studies = [];
          this.panel = "";
          this.journal = false;
          this.notify("Симуляция началась");
        }
        if (this.current.done) {
          this.stopTimer();
          this.panel = "report";
        }
      } catch (e) {
        this.stopTimer();
        if (e.status === 401) this.guest = true;
        else this.notify(e.message, true);
        if (e.status === 409 || (this.fast && e.status >= 500)) {
          this.busy = false;
          await this.load();
        }
      } finally {
        this.busy = false;
        if (this.pendingPause) {
          this.pendingPause = false;
          this.pause();
        }
      }
    },
    async logout() {
      try {
        await api("logout", {});
        this.stopTimer();
        location.replace("/");
      } catch (e) {
        this.notify(e.message, true);
      }
    },
    toggle(v) {
      this.panel = this.panel === v ? "" : v;
    },
    theme() {
      this.dark = !this.dark;
      localStorage.theme = this.dark ? "dark" : "light";
    },
    clearScriptResults() {
      this.studies = this.studies.filter((study) => !study.points);
      this.indicator = this.studies.at(-1)?.name || "";
    },
    select(s) {
      if (this.locked && s !== this.symbol) {
        this.notify("Завершите симуляцию для смены инструмента");
        return;
      }
      if (this.busy) return;
      this.clearScriptResults();
      this.$refs.search?.blur();
      this.panel = "";
      this.q = "";
      this.journal = false;
      this.load(s);
    },
    setTime(v) {
      if (this.locked && v !== this.interval) {
        this.notify("Интервал задан при создании симуляции");
        return;
      }
      if (this.busy) return;
      this.clearScriptResults();
      this.panel = "";
      this.load(this.symbol, v);
    },
    trade(side) {
      if (this.data.preview) {
        this.panel = "sim";
        return;
      }
      this.pause();
      this.side = side;
      this.panel = this.current.done ? "report" : "trade";
    },
    close(id) {
      this.act("close", { id });
    },
    show(t) {
      this.selected = t.id;
      this.panel = "detail";
    },
    pause() {
      if (this.fast && this.playing) {
        if (this.busy) {
          this.pendingPause = true;
          return;
        }
        this.act("pause");
        return;
      }
      this.stopTimer();
    },
    stopTimer() {
      clearInterval(this.timer);
      this.playing = false;
    },
    play() {
      if (this.fast) {
        this.act(this.playing ? "pause" : "play", { speed: this.speed });
        this.panel = "";
        return;
      }
      if (this.playing) {
        this.pause();
        return;
      }
      this.playing = true;
      this.timer = setInterval(() => this.act("step"), 1000 / this.speed);
      this.panel = "";
    },
    exportReport() {
      const s = this.current;
      const rows = [
        ["Сценарий", "Капитал", "Баланс", "PnL", "ROI %", "Время (сек)"],
        [
          s.scenario,
          s.capital,
          s.balance,
          s.balance - s.capital,
          100 * (s.balance / s.capital - 1),
          s.tick,
        ],
        [],
        [
          "Инструмент",
          "Сторона",
          "Лоты",
          "Открытие",
          "Закрытие",
          "Вход",
          "Выход",
          "PnL",
          "ROI %",
          "Причина",
        ],
        ...this.entries.map((t) => [
          t.symbol,
          t.side,
          t.size,
          date(t.start + t.opened),
          date(t.start + t.closed),
          t.entry,
          t.exit,
          t.pnl,
          t.roi,
          t.reason,
        ]),
      ];
      const a = document.createElement("a");
      a.href = URL.createObjectURL(
        new Blob(["\ufeff" + rows.map((r) => r.join(";")).join("\n")], {
          type: "text/csv;charset=utf-8",
        }),
      );
      a.download = "simulation-" + s.id + ".csv";
      a.click();
      setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    },
  },
};
</script>
<template>
  <Auth v-if="guest" />
  <main
    v-else
    class="desk"
    :class="{
      dark,
      wide,
      disconnected: offline,
      reporting: panel === 'report' || panel === 'detail',
    }"
  >
    <div v-if="offline" class="shade offline" role="alert">
      <b>⚠ &nbsp; Нет соединения — данные могут быть устаревшими</b
      ><button @click="network">Переподключиться</button>
    </div>
    <div class="skeleton" v-if="!data">
      <i></i><i></i><i></i><i><b v-for="i in 6"></b></i>
    </div>
    <div v-if="error" class="loadError">
      <span>⚠</span>
      <h2>
        {{
          data && !retryFailed
            ? "Не удалось загрузить данные"
            : "Ошибка загрузки"
        }}
      </h2>
      <p>{{ error }}</p>
      <button @click="load()">Повторить</button>
    </div>
    <template v-if="data">
      <header>
        <button
          @click="
            journal = false;
            panel = '';
          "
          title="График"
        >
          <img
            class="logo"
            :src="
              dark
                ? '/design/6f19898930395772.svg'
                : '/design/bba80e08bdc4c944.svg'
            "
          />
        </button>
        <div class="search" :class="{ raised: panel === 'search' }">
          <input
            ref="search"
            v-model="q"
            @focus="panel = 'search'"
            @click="panel = 'search'"
            @keydown.enter="
              tab === 0 && matches.length && select(matches[0][0])
            "
            placeholder="Поиск по инструменту, названию, ISIN или CUSIP"
          />
          <section class="pop results" v-if="panel === 'search'">
            <div class="tabs">
              <button
                v-for="(label, i) in fast
                  ? ['Инструменты']
                  : ['Инструменты', 'Сценарии', 'Пользователи']"
                :class="{ underline: i === tab }"
                @click="tab = i"
              >
                {{ label }}
              </button>
            </div>
            <template v-if="tab === 0">
              <div v-if="!fast" class="tabs">
                <button
                  v-for="c in [
                    'Все',
                    'Акции',
                    'Фонды',
                    'Фьючерсы',
                    'Форекс',
                    'Криптовалюты',
                    'Облигации',
                    'Экономика',
                  ]"
                  class="soft"
                  :class="{ active: c === category }"
                  @click="category = c"
                >
                  {{ c }}
                </button>
              </div>
              <select v-model="source">
                <option>Все источники</option>
                <option v-for="s in sources">{{ s }}</option>
              </select>
              <button
                class="item"
                v-for="[key, v] in matches"
                @click="select(key)"
              >
                <InstrumentBadge :symbol="key" /><strong>{{ key }}</strong>
                {{ v[0] }}<small>{{ v[1] }}</small
                ><span>{{ v[2] }}</span>
              </button>
              <p v-if="!matches.length">Ничего не найдено</p></template
            >
            <template v-else-if="tab === 1"
              ><p v-if="entries.length && !current.done">
                Завершите симуляцию, чтобы выбрать другой сценарий.
              </p>
              <button
                class="item"
                :disabled="entries.length && !current.done"
                v-for="s in scenarios.filter(match)"
                @click="
                  scenario = s;
                  panel = 'sim';
                "
              >
                {{ s }}
              </button></template
            >
            <template v-else>
              <button
                v-if="match(data.user.name)"
                class="item"
                @click="panel = 'profile'"
              >
                {{ data.user.name }}
              </button>
              <div v-for="name in data.people.filter(match)" class="item">
                {{ name }}
              </div>
            </template>
          </section>
        </div>
        <button class="chip stamp" @click="panel = 'sim'">{{ time }}</button>
        <button class="chip mode" @click="panel = 'sim'">
          ● &nbsp;Simulator Mode
        </button>
        <button title="Сменить тему" @click="theme">
          <img
            :src="
              dark
                ? '/design/e0bcf1bf878ce668.svg'
                : '/design/0eb0bd79313085c8.svg'
            "
          />
        </button>
        <button
          class="avatar"
          title="Профиль"
          @click="toggle('profile')"
        ></button>
      </header>
      <div class="workspace">
        <nav @mouseenter="wide = true" @mouseleave="wide = false">
          <button
            v-for="(label, i) in ['График', 'Журнал']"
            :class="{ here: journal === !!i }"
            :title="label"
            @click="
              journal = !!i;
              panel = '';
            "
          >
            <img
              :src="
                '/design/' +
                (i
                  ? dark
                    ? 'af8f4d384bcd8d81'
                    : 'ecb11c5f53d93399'
                  : dark
                    ? '2034882640139705'
                    : 'e7052e43420057c7') +
                '.svg'
              "
            /><span>{{ label }}</span>
          </button>
        </nav>
        <div class="frame">
          <Ledger
            v-if="journal"
            :journal="true"
            :entries="all"
            @detail="show"
            @select="select"
          />
          <template v-else>
            <section
              class="market"
              :class="{ refreshing: loading && !playing }"
            >
              <div class="toolbar" :class="{ detached: offline }">
                <button class="instrument" @click="$refs.search.focus()">
                  <InstrumentBadge :symbol="symbol" />
                  <div>
                    <strong>{{ symbol }}</strong><small>{{ info[2] }}</small>
                  </div>
                </button>
                <div class="quote" :class="change >= 0 ? 'up' : 'down'">
                  <strong>{{ fmt(last.c, data.precision) }}</strong><small
                    >{{ signed(change) }}%</small
                  >
                </div>
                <div class="intervals">
                  <button
                    v-for="n in fast
                      ? data.frames.map((v) => v / 60)
                      : [1, 5, 15, 60, 240, 1440]"
                    :class="{ active: n * 60 === interval }"
                    @click="setTime(n * 60)"
                  >
                    {{ tf(n) }}
                  </button>
                  <button
                    v-if="!fast"
                    title="Другие интервалы"
                    @click="toggle('intervals')"
                  >
                    ﹀
                  </button>
                </div>
                <button
                  class="toolbtn"
                  title="Тип графика"
                  @click="toggle('kind')"
                >
                  <img
                    :src="
                      dark
                        ? '/design/f9d7f0f65e6a6d69.svg'
                        : '/design/0a0c71f5bfbdbcc2.svg'
                    "
                  />
                </button>
                <button
                  class="toolbtn"
                  title="Индикаторы"
                  @click="panel = 'indicators'"
                >
                  <img
                    :src="
                      dark
                        ? '/design/7401b4c5673fc25f.svg'
                        : '/design/6a646cafcf2b95cf.svg'
                    "
                  />
                </button>
                <button
                  class="glass"
                  @click="panel = current.done ? 'report' : 'sim'"
                >
                  <img src="/design/7ed26a10c506934c.svg" />Симулятор рынка
                </button>
                <button
                  class="glass"
                  :disabled="!data.bars.length"
                  @click="trade('Long')"
                >
                  Торговать
                </button>
              </div>
              <div v-if="playing" class="playing">
                <button @click="pause">Ⅱ Пауза · {{ speed }}×</button>
              </div>
              <div v-if="!data.bars.length" class="no-data">
                <strong class="empty-candle">▯</strong>
                <h2>Нет данных за выбранный период</h2>
                <p>
                  Попробуйте выбрать другой инструмент или временной диапазон
                </p>
                <button
                  class="glass"
                  @click="panel = fast ? 'sim' : 'intervals'"
                >
                  Изменить период
                </button>
              </div>
              <MarketChart
                v-else
                :bars="data.bars"
                :precision="data.precision"
                :user="data.user.id"
                :session="current.id"
                :symbol="symbol"
                :interval="interval"
                :exchange="info[2]"
                :dark="dark"
                :daily="data.daily"
                :studies="studies"
                :kind="kind"
                :positions="active.filter((t) => t.symbol === symbol)"
                @trade="trade"
                @kind="toggle('kind')"
                @remove="removeStudy"
              />
            </section>
            <Ledger
              v-if="entries.length"
              :entries="entries"
              :busy="busy"
              @close="close"
              @select="select"
              @detail="show"
            />
          </template>
        </div>
      </div>
      <div
        class="shade"
        v-if="panel"
        :class="{
          clear: [
            'search',
            'profile',
            'trade',
            'kind',
            'intervals',
            'sim',
          ].includes(panel),
        }"
        @click.self="panel = ''"
      >
        <Indicators
          v-if="panel === 'indicators'"
          :user="data.user.id"
          :bars="data.bars"
          :remote="fast"
          :runner="data.runner"
          @custom="(points, name) => addStudy(name, period, 'panel', points)"
          :selected="indicator"
          :period="period"
          @close="panel = ''"
          @select="addStudy"
        />
        <section class="pop floating profile" v-if="panel === 'profile'">
          <b>{{ data.user.name }}</b><small>{{ data.user.email }}</small>
          <button type="button" class="down" @click="logout">
            <span aria-hidden="true">↪</span><span>Выйти</span>
          </button>
        </section>
        <div class="pop floating types" v-if="panel === 'kind'">
          <button
            v-for="v in ['Свечи', 'Монохромные свечи', 'Бары', 'Линия']"
            @click="
              kind = v;
              panel = '';
            "
            :class="{ active: kind === v }"
          >
            {{ v }}
          </button>
        </div>
        <form
          v-if="panel === 'intervals'"
          class="pop floating intervalsMenu"
          @submit.prevent="setTime(custom * unit)"
        >
          <b>＋ Добавить свой интервал</b>
          <div class="row">
            <input
              type="number"
              min="1"
              :max="604800 / unit"
              v-model.number="custom"
              required
            /><select v-model="unit">
              <option
                v-for="(v, k) in {
                  1: 'сек',
                  60: 'мин',
                  3600: 'ч',
                  86400: 'дн',
                }"
                :value="+k"
              >
                {{ v }}
              </option></select
            ><button class="primary">ОК</button>
          </div>
          <details
            v-for="(values, key) in {
              Секунды: [1, 5, 15, 30],
              Минуты: [60, 180, 300, 900, 1800],
              Часы: [3600, 7200, 14400, 43200],
              Дни: [86400, 604800],
            }"
          >
            <summary>{{ key }}</summary>
            <button type="button" v-for="v in values" @click="setTime(v)">
              {{ tf(v / 60) }}
            </button>
          </details>
        </form>
        <form
          class="pop floating ticket"
          v-if="panel === 'trade'"
          @submit.prevent="act('open', { side, size })"
        >
          <div class="row">
            <small>ТОРГОВЫЙ БЛОК</small
            ><button type="button" @click="panel = ''">×</button>
          </div>
          <div class="row">
            <b>{{ symbol }}</b><b>{{ fmt(last.c) }}</b>
          </div>
          <label
            >{{ fast ? "Размер, ед." : "Размер, лот"
            }}<input
              v-model.number="size"
              type="number"
              required
              min=".01"
              max="10000"
              step=".01"
          /></label>
          <div class="row">
            <button
              type="button"
              v-for="s in ['Long', 'Short']"
              @click="side = s"
              class="soft"
              :class="{ [s]: s === side }"
            >
              {{ s }}
            </button>
          </div>
          <button class="primary" :disabled="busy">Открыть сделку</button>
          <div class="sub">
            <small>ТЕКУЩАЯ СДЕЛКА</small>
            <p v-if="!active.length">Нет открытых позиций</p>
            <div v-for="t in active">
              <p>
                {{ t.symbol }} {{ t.side }} · {{ t.size }}
                {{ fast ? "ед." : "лот" }}
              </p>
              {{ fmt(t.entry) }} → {{ fmt(t.mark) }} <b>{{ signed(t.pnl) }} $</b
              ><button type="button" class="primary" @click="close(t.id)">
                Закрыть сделку
              </button>
            </div>
          </div>
          <div class="sub">
            <small>ИСТОРИЯ</small>
            <p
              class="row"
              v-for="t in entries.filter((t) => t.exit).slice(0, 4)"
            >
              {{ t.symbol }} {{ t.side }}
              <span :class="t.pnl >= 0 ? 'up' : 'down'"
                >{{ signed(t.pnl) }} $</span
              >
            </p>
          </div>
          <div class="sub">
            ИТОГ · {{ signed(current.equity - current.capital) }} $ ({{
              entries.length
            }})
          </div>
        </form>
        <section class="pop floating simulator" v-if="panel === 'sim'">
          <div class="row">
            <b>Симулятор рынка</b><button @click="panel = ''">×</button>
          </div>
          <div>{{ current.scenario }} · {{ time }}</div>
          <div>
            Баланс {{ fmt(current.balance) }} $ · PnL
            {{ signed(current.equity - current.capital) }} $
          </div>
          <template v-if="!current.done && !data.preview">
            <div class="row playback">
              <button
                class="primary"
                :disabled="busy && !playing"
                @click="play"
              >
                {{ playing ? "Пауза" : "Старт" }}</button><select
                v-model.number="speed"
                @change="pause"
              >
                <option v-for="v in [0.5, 1, 2, 4]" :value="v">
                  {{ v }}×
                </option></select
              ><button class="soft" :disabled="busy" @click="act('step')">
                Шаг {{ tf(interval / 60) }}
              </button>
            </div>
            <button
              class="soft"
              @click="
                pause();
                panel = 'finish';
              "
            >
              Завершить симуляцию
            </button>
          </template>
          <button
            v-else-if="current.done"
            class="soft"
            @click="panel = 'report'"
          >
            Результаты
          </button>
          <form
            v-if="current.done || (fast ? data.preview : !entries.length)"
            @submit.prevent="
              pause();
              act('restart', {
                scenario,
                capital,
                start_at: fast ? new Date(startAt).toISOString() : undefined,
              });
            "
          >
            <label v-if="fast"
              >Начало по местному времени<input
                type="datetime-local"
                v-model="startAt"
                required /></label
            ><label v-else
              >Сценарий<select v-model="scenario">
                <option v-for="v in scenarios">{{ v }}</option>
              </select></label
            >
            <label
              >Стартовый баланс, $<input
                v-model.number="capital"
                type="number"
                min="100"
                max="10000000"
                required
            /></label>
            <button class="primary">Новая симуляция</button>
          </form>
        </section>
        <section v-if="panel === 'finish'" class="modal">
          <h2>Завершить симуляцию?</h2>
          Все открытые позиции будут закрыты по текущим ценам.
          <div class="row">
            <button @click="panel = ''">Отмена</button
            ><button class="primary" @click="act('finish')">Завершить</button>
          </div>
        </section>
        <section v-if="panel === 'report'" class="modal report">
          <strong class="flag">🏁</strong>
          <h2>Симуляция завершена</h2>
          <small>Результаты симуляции</small>
          <div class="metrics">
            <div>
              PnL<b>{{ signed(current.balance - current.capital) }} $</b>
            </div>
            <div>
              ROI<b
                >{{ signed((current.balance / current.capital - 1) * 100) }}%</b
              >
            </div>
            <div>
              Сделок<b>{{ entries.length }}</b>
            </div>
            <div>
              Время<b
                >{{ Math.floor(current.tick / 3600) }} ч
                {{ Math.floor(current.tick / 60) % 60 }} мин
                {{ current.tick % 60 }} с</b
              >
            </div>
          </div>
          <div class="row">
            <button class="soft" @click="exportReport">Сохранить отчёт</button
            ><button class="primary" @click="panel = 'sim'">
              Новая симуляция
            </button>
          </div>
        </section>
        <section class="modal deal" v-if="panel === 'detail' && detail">
          <h2>
            <span class="beta">BETA</span>Сделка {{ detail.symbol }} ·
            {{ detail.side
            }}<small
              >ID #{{ detail.id }} · {{ detail.size }}
              {{ fast ? "ед." : "лот" }}</small
            >
          </h2>
          <div class="metrics">
            <div>
              Дата открытия<b>{{ date(detail.start + detail.opened) }}</b>
            </div>
            <div>
              Дата закрытия<b>{{
                detail.exit ? date(detail.start + detail.closed) : "Активна"
              }}</b>
            </div>
            <div>
              Длительность<b
                >{{
                  fmt(((detail.closed ?? detail.tick) - detail.opened) / 60, 2)
                }}
                мин</b
              >
            </div>
            <div>
              Результат<b :class="detail.pnl >= 0 ? 'up' : 'down'"
                >{{ signed(detail.roi) }}% · {{ signed(detail.pnl) }} $</b
              >
            </div>
            <div>
              Цена открытия<b>{{ fmt(detail.entry) }}</b>
            </div>
            <div>
              {{ detail.exit ? "Цена закрытия" : "Текущая цена"
              }}<b>{{ fmt(detail.mark) }}</b>
            </div>
          </div>
          <div class="row">
            <button class="soft" @click="panel = ''">Закрыть</button
            ><button class="primary" @click="select(detail.symbol)">
              Перейти к анализу
            </button>
          </div>
        </section>
      </div>
      <div v-if="toast" class="toast" :class="{ failed }" role="status">
        <i>{{ failed ? "!" : "✓" }}</i>
        <div>
          <b>{{ toast }}</b><small v-if="toast === 'Позиция открыта'"
            >{{ symbol }} · {{ side }} · {{ size }}
            {{ fast ? "ед." : "лот" }}</small
          >
        </div>
        <button @click="toast = ''">×</button>
      </div>
    </template>
  </main>
</template>
