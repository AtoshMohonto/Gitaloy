/**
 * The site ships ready-made CSS (assets/css/app.css), so the server needs no Node.
 * After using a new Tailwind class in a page, rebuild from the project folder:
 *   npx tailwindcss@3.4.17 -c tools/tailwind.config.js -i tools/app.css -o assets/css/app.css --minify
 *
 * Dark mode needs no "dark:" classes in the pages. The shades below are CSS variables
 * with one value for light and one for dark (html.dark). Backgrounds, texts and borders
 * have their own variables, because "emerald-900" as a text must become light in dark
 * mode while a button in "emerald-900" stays dark. Shades not listed never change.
 */
const path = require('path');
const plugin = require('tailwindcss/plugin');
const colors = require('tailwindcss/colors');
const root = path.resolve(__dirname, '..').replace(/\\/g, '/');

// [colour, shade]: dark value
const dark = {
  b: { // backgrounds
    white: '#13231d',
    slate: { 50: '#1a2c25', 100: '#22362e', 200: '#2c4239', 900: '#3b5349' },
    emerald: { 50: '#182d25', 100: '#1d4334' },
    amber: { 50: '#33290f', 100: '#46370f' },
    rose: { 50: '#3a1a22', 100: '#4d202c' },
    red: { 50: '#3a1a1c' },
    indigo: { 50: '#23264a' },
  },
  t: { // texts
    slate: { 400: '#9db0a7', 500: '#a9bab2', 600: '#b8c7c0', 700: '#cbd7d1', 800: '#dfe8e3', 900: '#f1f6f3' },
    emerald: { 600: '#5fd3a4', 700: '#6fdcaf', 800: '#8ae6c1', 900: '#b5f1d8', 950: '#d8f8ea' },
    amber: { 600: '#f8c04f', 700: '#f8c04f', 800: '#fbcf74', 900: '#fcdc9b', 950: '#fdeac3' },
    rose: { 700: '#fda4b4', 900: '#fecdd6' },
    red: { 500: '#fca5a5', 600: '#fca5a5', 700: '#fca5a5' },
    indigo: { 600: '#b9c0ff', 700: '#b9c0ff' },
  },
  l: { // lines
    slate: { 100: '#263b33', 200: '#2f463c', 300: '#53695f', 900: '#cbd7d1' },
    emerald: { 50: '#1f3a30', 100: '#24443a', 200: '#30574a', 300: '#3f6e5e' },
    amber: { 200: '#6b5416', 300: '#8a6c1b' },
    rose: { 200: '#7a3344' },
    red: { 200: '#7a3338' },
  },
};

const rgb = (hex) => hex.slice(1).match(/../g).map((part) => parseInt(part, 16)).join(' ');
const full = (hex) => (hex.length === 4 ? '#' + [...hex.slice(1)].map((c) => c + c).join('') : hex);
const light = {};
const night = {};
const theme = { b: {}, t: {}, l: {} };
for (const [kind, set] of Object.entries(dark)) {
  for (const [name, value] of Object.entries(set)) {
    const shades = typeof value === 'string' ? { '': value } : value;
    for (const [shade, hex] of Object.entries(shades)) {
      const variable = `--${kind}-${name}${shade ? '-' + shade : ''}`;
      const original = shade ? colors[name][shade] : colors[name];
      light[variable] = rgb(full(original));
      night[variable] = rgb(hex);
      const color = `rgb(var(${variable}) / <alpha-value>)`;
      if (shade) (theme[kind][name] ??= { ...colors[name] })[shade] = color;
      else theme[kind][name] = color;
    }
  }
}

module.exports = {
  darkMode: 'class',
  content: [`${root}/*.php`, `${root}/{admin,includes,modules}/**/*.php`, `${root}/assets/js/{app,offline}.js`],
  theme: {
    extend: {
      fontFamily: { sans: ['"Hind Siliguri"', 'system-ui', 'sans-serif'] },
      backgroundColor: theme.b,
      textColor: theme.t,
      borderColor: theme.l,
      divideColor: theme.l,
    },
  },
  plugins: [plugin(({ addBase }) => {
    addBase({ ':root': light });
    addBase({ '@media screen': { 'html.dark': night } }); // paper stays light
  })],
};
