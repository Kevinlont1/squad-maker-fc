// "npm run open": start Chrome met remote debugging en een eigen profiel
// (scanner/.chrome-profile), met de EA webapp open. De eerste keer log je in;
// daarna onthoudt dit profiel je login. Draait naast je gewone Chrome.

const fs = require('fs');
const path = require('path');
const { spawn } = require('child_process');

const config = require('./config.json');
const PROFILE_DIR = path.join(__dirname, '.chrome-profile');

function findChrome() {
  return [
    process.env.CHROME_PATH,
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
    process.env.LOCALAPPDATA && path.join(process.env.LOCALAPPDATA, 'Google/Chrome/Application/chrome.exe'),
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    '/usr/bin/google-chrome',
  ].filter(Boolean).find((p) => fs.existsSync(p)) || null;
}

const port = config.chrome_debug_port || 9223;
const chromePath = findChrome();
if (!chromePath) {
  console.error(
    'chrome.exe niet gevonden. Zet CHROME_PATH, of start Chrome zelf met:\n' +
    `  chrome.exe --remote-debugging-port=${port} --user-data-dir="${PROFILE_DIR}" "${config.ea_url}"`
  );
  process.exit(1);
}

fs.mkdirSync(PROFILE_DIR, { recursive: true });
const child = spawn(chromePath, [
  `--remote-debugging-port=${port}`,
  `--user-data-dir=${PROFILE_DIR}`,
  '--no-first-run',
  '--no-default-browser-check',
  config.ea_url,
], { detached: true, stdio: 'ignore' });
child.unref();

console.log(`Chrome gestart (debug-poort ${port}) met de EA webapp.`);
console.log('Log in (alleen de eerste keer) en wacht tot je op het Home-scherm bent. Daarna: npm run scan');
