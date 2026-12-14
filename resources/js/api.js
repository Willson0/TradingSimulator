export const fast = document.querySelector("meta[name=fast]")?.dataset || null;
export async function api(path, body, method) {
  const res = await fetch("/api/" + path, {
    method: method || (body ? "POST" : "GET"),
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": document.querySelector("[name=csrf-token]").content,
    },
    body: JSON.stringify(body),
  });
  if (res.status === 419) {
    location.reload();
    throw Error("Сессия истекла");
  }

  if (
    fast &&
    [401, 403].includes(res.status) &&
    path !== "login" &&
    path !== "run" &&
    !path.startsWith("jobs/")
  ) {
    location.replace(
      "/?error=" + (res.status === 403 ? "subscription" : "expired"),
    );
  }
  if (res.status === 204) return null;
  let data;
  try {
    data = await res.json();
  } catch (cause) {
    throw Object.assign(new Error("Некорректный ответ сервера", { cause }), {
      status: res.ok ? 502 : res.status,
    });
  }
  if (!res.ok)
    throw Object.assign(
      Error(
        res.status >= 500 && !fast
          ? "Ошибка сервера"
          : Object.values(data.errors || {}).flat()[0] ||
              data.message ||
              "Ошибка сервера",
      ),
      { status: res.status },
    );
  return data;
}
export const fmt = (n, d = 5) =>
  (Number(n) || 0).toLocaleString("ru-RU", { maximumFractionDigits: d });
export const signed = (n) => (n > 0 ? "+" : "") + fmt(n, 2);
export const tf = (n) =>
  n < 1
    ? Math.round(n * 60) + "s"
    : n === 10080
      ? "1W"
      : n === 1440
        ? "1D"
        : n >= 60 && n % 60 === 0
          ? n / 60 + "h"
          : n + "m";
export const date = (t) =>
  new Date(t * 1000).toLocaleString("ru-RU", {
    day: "2-digit",
    month: "2-digit",
    year: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
  });
