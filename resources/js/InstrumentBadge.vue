<script>
import us from "flag-icons/flags/1x1/us.svg";
import eu from "flag-icons/flags/1x1/eu.svg";
import gb from "flag-icons/flags/1x1/gb.svg";
import de from "flag-icons/flags/1x1/de.svg";
import ru from "flag-icons/flags/1x1/ru.svg";
import jp from "flag-icons/flags/1x1/jp.svg";
import ca from "flag-icons/flags/1x1/ca.svg";
import au from "flag-icons/flags/1x1/au.svg";
import ch from "flag-icons/flags/1x1/ch.svg";

const assets = {
  USD: us,
  EUR: eu,
  GBP: gb,
  JPY: jp,
  CAD: ca,
  AUD: au,
  CHF: ch,
  RUB: ru,
  IRUS: ru,
  GER40: de,
  NAS100: us,
  SPX: us,
  SPY: us,
  US10Y: us,
  DXY: us,
  AAPL: us,
  MSFT: us,
};
const marks = { BTC: "₿", ETH: "Ξ", XAU: "Au" };
export default {
  props: { symbol: String },
  computed: {
    codes() {
      const key = this.symbol.split(" ")[0].toUpperCase().replace("/", "");
      if (key === "BTC.D") return ["BTC"];
      if (key.length === 6 && (assets[key.slice(3)] || marks[key.slice(3)]))
        return [key.slice(0, 3), key.slice(3)];
      return [key];
    },
    assets() {
      return assets;
    },
    marks() {
      return marks;
    },
  },
};
</script>
<template>
  <span class="asset-badge" aria-hidden="true">
    <span v-for="(code, i) in codes" :key="i" :class="['token', code]">
      <img v-if="assets[code]" :src="assets[code]" alt="" />
      <template v-else>{{ marks[code] || code.slice(0, 2) }}</template>
    </span>
  </span>
</template>
<style scoped>
.asset-badge {
  display: inline-block;
  position: relative;
  width: 25px;
  height: 25px;
  flex-shrink: 0;
  container-type: inline-size;
}
.token {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  overflow: hidden;
  border-radius: 50%;
  background: #5663c5;
  color: white;
  font:
    700 49cqw Manrope,
    sans-serif;
}
.token img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.token:not(:only-child) {
  width: 72%;
  height: 72%;
  font-size: 37cqw;
}
.token + .token {
  inset: auto 0 0 auto;
  outline: 1.5px solid var(--shell);
}
.BTC {
  background: #f7931a;
}
.XAU {
  background: #bb8515;
}
</style>
