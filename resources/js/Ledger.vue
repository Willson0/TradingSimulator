<script>
import { fmt, date, signed } from "./api";
export default {
  props: ["entries", "journal", "busy"],
  emits: ["detail", "close", "select"],
  data() {
    return {
      history: false,
      status: "Все статусы",
      result: "Любой результат",
      from: "",
      to: "",
      calendar: false,
    };
  },
  computed: {
    filtered() {
      return this.entries.filter((t) => {
        const time = (t.start + t.opened) * 1000;
        if (!this.journal) return this.history === !!t.exit;
        return (
          (!this.from || time >= new Date(this.from + "T00:00:00")) &&
          (!this.to || time <= new Date(this.to + "T23:59:59")) &&
          (this.status === "Все статусы" ||
            (this.status === "Закрыта") === !!t.exit) &&
          (this.result === "Любой результат" ||
            (this.result === "Прибыль"
              ? t.pnl > 0
              : this.result === "Убыток"
                ? t.pnl < 0
                : t.pnl === 0))
        );
      });
    },
    heads() {
      return this.journal
        ? [
            "Инструмент",
            "Открытие",
            "Закрытие",
            "PNL (ROI)",
            "Статус",
            "Детали",
          ]
        : [
            "Инструмент",
            "Направление",
            "Цена входа",
            this.history ? "Цена выхода" : "Цена маркировки",
            "PNL (ROI)",
            "Действия",
          ];
    },
  },
  methods: {
    date,
    fmt,
    signed,
    reset() {
      this.from = this.to = "";
      this.status = "Все статусы";
      this.result = "Любой результат";
      this.calendar = false;
    },
  },
};
</script>
<template>
  <section class="ledger" :class="{ journal }">
    <div v-if="journal" class="filters">
      <button @click="calendar = !calendar">
        <img src="/design/8963edfae65960f8.svg" /><span
          ><small>Период</small>{{ from || "С начала" }} —
          {{ to || "сейчас" }}</span
        >⌄
      </button>
      <select v-model="status">
        <option>Все статусы</option>
        <option>Активна</option>
        <option>Закрыта</option>
      </select>
      <select v-model="result">
        <option>Любой результат</option>
        <option>Прибыль</option>
        <option>Убыток</option>
        <option>Без изменений</option>
      </select>
      <button class="link" @click="reset">Сбросить все фильтры</button>
      <div v-if="calendar" class="pop dates">
        <label>С<input type="date" v-model="from" :max="to" /></label
        ><label>По<input type="date" v-model="to" :min="from" /></label
        ><button class="primary" @click="calendar = false">Применить</button>
      </div>
    </div>
    <div class="tabs" v-else>
      <button :class="{ active: !history }" @click="history = false">
        Позиции <i>{{ entries.filter((t) => !t.exit).length }}</i></button
      ><button :class="{ active: history }" @click="history = true">
        История
      </button>
    </div>
    <div class="scroll">
      <table>
        <thead>
          <tr>
            <th v-for="head in heads">{{ head }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="t in filtered" :key="t.id">
            <td :data-label="heads[0]">
              <button @click="$emit('select', t.symbol)">{{ t.symbol }}</button>
            </td>
            <template v-if="journal"
              ><td :data-label="heads[1]">{{ date(t.start + t.opened) }}</td>
              <td :data-label="heads[2]">
                {{ t.exit ? date(t.start + t.closed) : "–" }}
              </td></template
            >
            <template v-else
              ><td
                :data-label="heads[1]"
                :class="t.side === 'Long' ? 'up' : 'down'"
              >
                {{ t.side }}
              </td>
              <td :data-label="heads[2]">{{ fmt(t.entry) }}</td>
              <td :data-label="heads[3]">{{ fmt(t.mark) }}</td></template
            >
            <td
              :data-label="journal ? heads[3] : heads[4]"
              :class="t.pnl >= 0 ? 'up' : 'down'"
            >
              {{ journal ? signed(t.roi) + "%" : signed(t.pnl) + " $"
              }}<small v-if="!journal">{{ signed(t.roi) }}%</small>
            </td>
            <td
              :data-label="heads[4]"
              v-if="journal"
              :class="t.exit ? (t.pnl >= 0 ? 'up' : 'down') : ''"
            >
              {{ t.exit ? "Закрыта" : "Активна" }}
            </td>
            <td :data-label="heads[5]">
              <button
                v-if="!journal && !t.exit"
                title="Закрыть сделку"
                :disabled="busy"
                @click="$emit('close', t.id)"
              >
                ╳</button
              ><button
                :class="{ soft: journal }"
                title="Подробнее"
                @click="$emit('detail', t)"
              >
                {{ journal ? "Подробнее" : "⤢" }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p class="empty" v-if="!filtered.length">
      {{
        journal
          ? "Нет данных"
          : history
            ? "Нет завершённых сделок"
            : "Нет открытых позиций"
      }}
    </p>
  </section>
</template>
