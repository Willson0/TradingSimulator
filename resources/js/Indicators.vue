<script>
import { api } from "./api";
import { names } from "./indicators";
export default {
  props: ["remote", "runner", "selected", "user", "bars", "period"],
  emits: ["custom", "select", "close"],
  data() {
    return {
      q: "",
      library: [],
      versions: [],
      currentId: null,
      loading: false,
      warning: "",
      confirmDelete: false,
      placement: "panel",
      names,
      tab: 0,
      group: 0,
      n: this.period,
      editor: false,
      running: false,
      error: "",
      result: "",
      file: "Volatility Signals.py",
      scripts: {
        "Volatility Signals.py":
          'def calculate_signal(data):\n    rsi = compute_rsi(data, 14)\n    return "Short" if rsi > 70 else "Long" if rsi < 30 else "Hold"',
        "Portfolio Risk.py":
          "def calculate_signal(data):\n    return min(data) / max(data) - 1",
        "Volume Profile.py":
          "def calculate_signal(data):\n    from collections import Counter\n    return Counter(round(x, 3) for x in data).most_common(5)",
        ...JSON.parse(localStorage.getItem("scripts:" + this.user) || "{}"),
      },
    };
  },
  computed: {
    items() {
      return (
        this.tab === 2
          ? this.remote
            ? this.library.map((v) => v.name)
            : Object.keys(this.scripts)
          : this.group
            ? ["Объём", "Изменение цены, %"]
            : this.names.filter(
                (v) =>
                  this.tab === 0 ||
                  ["ADR", "RSI", "SMA", "EMA", "Bollinger BandWidth"].includes(
                    v,
                  ),
              )
      ).filter((v) => v.toLowerCase().includes(this.q.toLowerCase()));
    },
  },
  beforeUnmount() {
    this.stop();
  },
  methods: {
    stop() {
      this.worker?.terminate();
      clearTimeout(this.poll);
      this.job = null;
      clearTimeout(this.timeout);
      this.running = false;
    },
    async refreshLibrary() {
      this.loading = true;
      this.warning = "";
      try {
        this.library = (await api("indicators")).items;
      } catch (e) {
        this.warning = e.message;
      } finally {
        this.loading = false;
      }
    },
    async openRemote(item) {
      this.confirmDelete = false;
      this.error = this.result = this.warning = "";
      this.versions = [];
      try {
        if (item) {
          const rec = this.library.find((v) => v.name === item);
          const script = await api("indicators/" + encodeURIComponent(rec.id));
          this.currentId = rec.id;
          this.file = script.name;
          this.scripts[this.file] = script.code;
          this.n = script.parameters?.period ?? this.period;
          this.description = script.description ?? "";
          this.versions = (
            await api("indicators/" + encodeURIComponent(rec.id) + "/versions")
          ).versions;
        } else {
          const file = prompt("Название индикатора")?.trim();
          if (!file) return;
          if (this.library.some((v) => v.name === file))
            throw Error("Это название занято");
          this.file = file;
          this.currentId = null;
          this.description = "";
          this.scripts[file] = "def calculate(data, params):\n    return []";
        }
        this.editor = true;
      } catch (e) {
        this.warning = e.message;
      }
    },
    async persist() {
      const id = this.currentId;
      const res = await api(
        id ? "indicators/" + encodeURIComponent(id) : "indicators",
        {
          name: this.file,
          description: this.description,
          code: this.scripts[this.file],
          parameters: { period: this.n },
        },
        id ? "PUT" : "POST",
      );
      this.currentId = res.id;
      return res;
    },
    async removeRemote() {
      if (!this.confirmDelete) {
        this.confirmDelete = true;
        return;
      }
      try {
        await api(
          "indicators/" + encodeURIComponent(this.currentId),
          undefined,
          "DELETE",
        );
        this.editor = false;
        await this.refreshLibrary();
      } catch (e) {
        this.warning = e.message;
      }
    },
    async saveEditor() {
      if (this.loading) return;
      this.loading = true;
      try {
        if (this.remote) {
          await this.persist();
          await this.refreshLibrary();
        } else this.save();
        this.editor = false;
      } catch (e) {
        this.warning = e.message;
      } finally {
        this.loading = false;
      }
    },
    async runRemote() {
      this.running = true;
      this.error = this.result = "";
      try {
        const rec = await this.persist();
        const job = await api("run", {
          indicator_id: String(rec.id),
          version: rec.version,
          period: this.n,
        });
        this.job = job.job_id;
        const until = Date.now() + 60000;
        const check = async () => {
          try {
            if (this.job !== job.job_id) return;
            const status = await api("jobs/" + encodeURIComponent(job.job_id));
            if (this.job !== job.job_id) return;
            if (status.status === "completed") {
              this.stop();
              const points = Object.fromEntries(
                status.result.map((v) => [
                  Date.parse(v.timestamp) / 1000,
                  v.value,
                ]),
              );
              this.$emit("custom", points, this.file);
              return;
            }
            if (status.status === "failed")
              throw Error(status.error?.message || "Ошибка выполнения");
            if (Date.now() > until) throw Error("Истекло время ожидания");
            this.poll = setTimeout(check, 900);
          } catch (e) {
            this.stop();
            this.error = e.message;
          }
        };
        await check();
      } catch (e) {
        this.stop();
        this.error = e.message;
      }
    },
    choose(item) {
      if (this.tab === 2) {
        if (this.remote) {
          this.openRemote(item);
          return;
        }
        this.file = item;
        this.editor = true;
        this.error = this.result = "";
      } else
        this.$emit(
          "select",
          this.placement === "panel" &&
            item === this.selected &&
            this.n === this.period
            ? ""
            : item,
          [
            "Percentage Volume Oscillator",
            "Percentage Price Oscillator",
            "Negative Volume Index",
          ].includes(item)
            ? 14
            : this.n,
          this.placement,
        );
    },
    save() {
      localStorage.setItem(
        "scripts:" + this.user,
        JSON.stringify(this.scripts),
      );
    },
    run() {
      if (this.remote) {
        this.runRemote();
        return;
      }
      this.save();
      this.stop();
      this.running = true;
      this.error = this.result = "";
      this.worker = new Worker("/strategy.js", { type: "module" });
      this.worker.onmessage = ({ data }) => {
        this.stop();
        this.error = data.error?.replace(
          /^[\s\S]*?(?=  File "<exec>")/,
          "Traceback\n",
        );
        this.result = data.result;
      };
      this.worker.onerror = () => {
        this.stop();
        this.error = "Ошибка загрузки Python";
      };
      this.timeout = setTimeout(() => {
        this.stop();
        this.error = "Превышено время выполнения";
      }, 20000);
      this.worker.postMessage({
        code: this.scripts[this.file],
        prices: this.bars.map((b) => b.c),
      });
    },
  },
};
</script>
<template>
  <section class="modal indicators" :class="{ pythonFailure: error }">
    <div class="row">
      <b>{{ editor ? file : "Индикаторы" }}</b><button @click="$emit('close')">
        ×
      </button>
    </div>
    <p class="down" v-if="warning">{{ warning }}</p>
    <template v-if="!editor">
      <input placeholder="Поиск" v-model="q" />
      <div class="browser">
        <aside>
          <small>Встроенные</small
          ><button
            v-for="(v, i) in ['Техника', 'Фундаментальные']"
            :class="{ highlight: i === group }"
            @click="
              group = i;
              tab = 0;
            "
          >
            {{ v }}
          </button>
        </aside>
        <div>
          <div class="tabs">
            <button
              v-for="(v, i) in ['Индикаторы', 'Избранное', 'Мои скрипты']"
              :class="{ active: i === tab }"
              @click="
                tab = i;
                if (remote && i === 2) refreshLibrary();
              "
            >
              {{ v }}
            </button>
          </div>
          <button
            v-if="tab === 2 && remote"
            @click="openRemote(null)"
            class="soft"
          >
            ＋ Новый индикатор</button
          ><small v-if="loading">Загрузка…</small
          ><label v-if="tab !== 2"
            >Период
            <input
              type="number"
              min="2"
              max="100"
              v-model.number="n"
              @change="n = Math.min(100, Math.max(2, Math.round(n) || 14))"
            /><select v-model="placement">
              <option value="panel">В отдельной панели</option>
              <option value="add">Добавить панель</option>
              <option value="overlay">Поверх графика</option>
            </select></label
          >
          <button class="item" v-for="item in items" @click="choose(item)">
            {{ item }} {{ item === selected ? "✓" : "" }}
          </button>
          <p v-if="!items.length">Ничего не найдено</p>
        </div>
      </div></template
    >
    <template v-else>
      <div v-if="remote" class="row">
        <label
          >Период
          <input type="number" v-model.number="n" min="2" max="100" /></label
        ><small
          >Версии {{ versions.map((v) => v.version).join(", ") || "—" }}</small
        ><button v-if="currentId" class="down" @click="removeRemote">
          {{ confirmDelete ? "Подтвердить удаление" : "Удалить" }}
        </button>
      </div>
      <small v-else
        >Запускайте только свой код. Скрипт выполняется в браузере с доступом к
        сайту.</small
      ><textarea
        spellcheck="false"
        rows="10"
        v-model="scripts[file]"
      ></textarea>
      <small v-if="remote"
        >calculate(data, params) ·
        {{
          runner
            ? "При запуске сохранится новая версия"
            : "Исполнение отключено до подключения Indicator Runner"
        }}</small
      ><small v-else
        >calculate_signal(data) получает список цен закрытия. Доступна функция
        compute_rsi(data, n).</small
      >
      <div v-if="error" class="down">
        <button
          class="retry-code"
          @click="
            error = '';
            $nextTick(() => $el.querySelector('textarea').focus());
          "
        >
          Исправить
        </button>
        <b>Ошибка Python-кода</b>
        <pre>{{ error }}</pre>
      </div>
      <pre v-if="result">Результат · {{ result }}</pre>
      <div class="row">
        <button
          @click="
            stop();
            editor = false;
          "
        >
          Назад</button
        ><button @click="saveEditor" :disabled="running || loading">
          Сохранить</button
        ><button
          class="primary"
          v-if="!remote || runner"
          @click="running ? stop() : run()"
        >
          {{
            running
              ? "Остановить"
              : error
                ? "Исправить и запустить"
                : "Запустить"
          }}
        </button>
      </div>
    </template>
  </section>
</template>
