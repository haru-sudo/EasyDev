// Writes demo members used by previews (DEMO_MODE=1). Never contains real data.
const fs = require('fs');
const path = require('path');
const demo = [
  { name: 'Alex Morgan', team: 'Planning', role: 'Leader' },
  { name: 'Sam Lee', team: 'Outreach', role: 'Sub-leader' },
  { name: 'Jordan Patel', team: 'Planning' },
  { name: 'Riley Chen', team: 'Finance' },
];
fs.writeFileSync(path.join(__dirname, '..', 'data', 'members.demo.json'), JSON.stringify(demo, null, 2));
console.log(`wrote ${demo.length} demo members`);
