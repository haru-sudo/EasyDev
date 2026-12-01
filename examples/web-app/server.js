// A tiny team website with no dependencies. Members are read from data/members.json.
const http = require('http');
const fs = require('fs');
const path = require('path');

const port = Number(process.env.PORT || 3000);
const dataFile = path.join(__dirname, 'data', process.env.DEMO_MODE ? 'members.demo.json' : 'members.json');

function members() {
  try {
    return JSON.parse(fs.readFileSync(dataFile, 'utf8'));
  } catch {
    return [];
  }
}

function page(list) {
  const rows = list.map((m) => `<li><strong>${m.name}</strong> <span class="team">${m.team}</span> ${m.role ?? ''}</li>`).join('\n');
  return fs.readFileSync(path.join(__dirname, 'public', 'index.html'), 'utf8').replace('<!--MEMBERS-->', rows);
}

http.createServer((req, res) => {
  if (req.url === '/style.css') {
    res.writeHead(200, { 'Content-Type': 'text/css' });
    return res.end(fs.readFileSync(path.join(__dirname, 'public', 'style.css')));
  }
  if (req.url === '/api/members') {
    res.writeHead(200, { 'Content-Type': 'application/json' });
    return res.end(JSON.stringify(members()));
  }
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
  res.end(page(members()));
}).listen(port, () => console.log(`team site on http://localhost:${port}`));
