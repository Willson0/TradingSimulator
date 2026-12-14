<script>
import { api, fast } from "./api";
import stillLogo from "../images/a1824e382d26c1e4.png";
export default {
  data() {
    const params = new URLSearchParams(location.search);
    return {
      fast,
      stillLogo,
      mode:
        !fast && location.pathname.startsWith("/reset/") ? "reset" : "login",
      login: params.get("email") || "",
      password: "",
      visible: false,
      busy: false,
      message:
        {
          expired: "Сессия истекла. Войдите снова.",
          subscription: "Нет активной подписки",
          config: "Для входа через Яндекс нужны ключи OAuth",
          oauth: "Не удалось войти через Яндекс",
          existing: "Войдите по email и паролю",
        }[params.get("error")] || "",
      titles: {
        login: "Авторизация",
        forgot: "Восстановление",
        reset: "Новый пароль",
      },
    };
  },
  methods: {
    locationReset() {
      location.assign(this.fast.reset);
    },
    change(mode) {
      this.mode = mode;
      this.message = "";
      this.password = "";
    },
    async submit() {
      this.busy = true;
      this.message = "";
      try {
        const body =
          this.mode === "login"
            ? {
                [this.fast ? "email" : "login"]: this.login,
                password: this.password,
              }
            : this.mode === "forgot"
              ? { email: this.login }
              : {
                  email: this.login,
                  password: this.password,
                  token: location.pathname.split("/").pop(),
                };
        await api(this.mode, body);
        if (this.mode === "forgot" || this.mode === "reset") {
          const reset = this.mode === "reset";
          this.change("login");
          history.replaceState(null, "", "/");
          this.message = reset
            ? "Пароль обновлён"
            : "Если адрес зарегистрирован, мы отправили ссылку на почту";
        } else location.replace("/");
      } catch (e) {
        this.message =
          e.message === "Неверный логин или пароль"
            ? "Неверный пароль"
            : e.message;
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>
<template>
  <main class="auth">
    <picture class="reveal" aria-hidden="true">
      <source media="(prefers-reduced-motion: reduce)" :srcset="stillLogo" />
      <img :src="'/intro.gif'" alt="" />
    </picture>
    <form
      @submit.prevent="submit"
      :class="{ filled: login && password }"
      @input="message = ''"
    >
      <h1>{{ titles[mode] }}</h1>
      <input
        required
        v-model.trim="login"
        :type="mode === 'login' ? 'text' : 'email'"
        :placeholder="
          mode === 'login' && !fast ? 'Email или номер телефона' : 'Email'
        "
        autocomplete="username"
      />
      <label v-if="mode !== 'forgot'"
        ><input
          required
          v-model="password"
          :type="visible ? 'text' : 'password'"
          placeholder="Пароль"
          :minlength="mode === 'login' ? 1 : 8"
          :maxlength="fast ? undefined : 72"
          :class="{ invalid: message && mode === 'login' }"
          :autocomplete="
            mode === 'login' ? 'current-password' : 'new-password'
          " />
        <button
          type="button"
          aria-label="Показать пароль"
          @click="visible = !visible"
        >
          <img
            src="/design/cb2c9ec62d9cd85e.svg"
            :style="{ opacity: visible ? 0.45 : 1 }"
          /></button
      ></label>
      <button
        type="button"
        class="link"
        v-if="mode === 'login' && (!fast || fast.reset)"
        @click="fast ? locationReset() : change('forgot')"
      >
        Забыли пароль?
      </button>
      <p role="alert" :class="{ authError: message && mode === 'login' }">
        {{ message }}
      </p>
      <button
        class="submit"
        :disabled="busy || !login || (mode !== 'forgot' && !password)"
      >
        {{
          {
            login: "Войти",
            forgot: "Отправить ссылку",
            reset: "Изменить пароль",
          }[mode]
        }}
      </button>
      <a
        v-if="mode === 'login' && (!fast || fast.yandex)"
        :href="fast ? fast.yandex : '/yandex'"
        ><img src="/design/d825a7e8cc2ea5c9.svg" />Войти через Yandex</a
      >
    </form>
  </main>
</template>
