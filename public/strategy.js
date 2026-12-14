import { loadPyodide } from "/python/pyodide.mjs";
self.onmessage = async ({ data: { code, prices } }) => {
  try {
    const py = await loadPyodide({ indexURL: "/python/" });
    const result = py.runPython(`def compute_rsi(data, n=14):
    if len(data) <= n: return None
    changes=[b-a for a,b in zip(data,data[1:])]
    gain=sum(max(0,x) for x in changes[:n])/n
    loss=sum(max(0,-x) for x in changes[:n])/n
    for x in changes[n:]:
        gain=(gain*(n-1)+max(0,x))/n
        loss=(loss*(n-1)+max(0,-x))/n
    return 100*gain/(gain+loss) if gain+loss else 50

${code}
str(calculate_signal(${JSON.stringify(prices)}))`);
    self.postMessage({ result: String(result).slice(0, 2000) });
  } catch (e) {
    self.postMessage({ error: String(e).slice(-1800) });
  }
};
