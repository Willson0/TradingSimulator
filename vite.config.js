import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
const logo = readFileSync("resources/images/24da476f2fba1069.png");
const loop = logo.indexOf(
  Buffer.from("\x21\xff\x0bNETSCAPE2.0\x03\x01\x00\x00\x00", "latin1"),
);
if (loop < 0) throw new Error("Missing GIF loop extension");
const frameControl = Buffer.from([0x21, 0xf9, 0x04]);
for (
  let offset = logo.indexOf(frameControl);
  offset >= 0;
  offset = logo.indexOf(frameControl, offset + 8)
) {
  if (logo[offset + 7] === 0 && logo.readUInt16LE(offset + 4) === 1)
    logo.writeUInt16LE(2, offset + 4);
}
writeFileSync(
  "public/intro.gif",
  Buffer.concat([logo.subarray(0, loop), logo.subarray(loop + 19)]),
);
const python = "public/python";
mkdirSync(python, { recursive: true });
for (const file of [
  "pyodide.mjs",
  "pyodide.asm.mjs",
  "pyodide.asm.wasm",
  "python_stdlib.zip",
  "pyodide-lock.json",
])
  copyFileSync("node_modules/pyodide/" + file, python + "/" + file);
export default defineConfig({
  plugins: [
    laravel({ input: ["resources/js/app.js"], refresh: true }),
    vue({ template: { transformAssetUrls: false } }),
  ],
});
