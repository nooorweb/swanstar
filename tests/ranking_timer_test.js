// Exercise the timer functions used by both ranking pages without network access.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const page of ['agency_pk', 'official_ranking']) {
  const source = fs.readFileSync(`${__dirname}/../public/${page}.php`, 'utf8');
  const clock = source.slice(source.indexOf('    function applyServerClock('), source.indexOf('    setInterval(renderCountdown,'));
  const ctx = vm.createContext({ assert, performance: { now: () => ctx.now }, now: 0 });
  vm.runInContext(`
    let serverRemainingSec, serverElapsedSec, eventOngoing, eventRunning, syncLocalMs, clockReady, eventEnded, eventFrozen, endReloadTriggered = false;
    const cdDaysEl = {}, cdHoursEl = {}, cdMinutesEl = {}, cdSecondsEl = {}, endedBadgeEl = {};
    let refreshes = 0;
    function requestBoardRefresh() { refreshes++; }
    function pad2(n) { return String(Math.max(0, Math.floor(n))).padStart(2, '0'); }
    ${clock}
    applyServerClock(0, false, false, 'active', true, 86400);
    assert.equal(eventEnded, false);
    assert.equal(cdDaysEl.textContent, '01');
    assert.equal(endedBadgeEl.textContent, 'Time since event started');
  `, ctx);
  ctx.now = 2300;
  vm.runInContext(`
    renderCountdown();
    assert.equal(cdSecondsEl.textContent, '02');
    assert.equal(refreshes, 0);
    applyServerClock(0, false, false, 'upcoming', true, 0);
    assert.equal(eventEnded, false);
    assert.equal(cdSecondsEl.textContent, '00');
    assert.equal(endedBadgeEl.textContent, 'Event Starts Soon');
  `, ctx);
  ctx.now = 5300;
  vm.runInContext(`
    renderCountdown();
    assert.equal(cdSecondsEl.textContent, '00');
    // Dec 2 at 00:00 PKT through Jan 1 at 00:00 PKT is 30 days.
    applyServerClock(30 * 86400, false, false, 'active', false, 86400);
    assert.equal(cdDaysEl.textContent, '30');
    assert.equal(cdHoursEl.textContent, '00');
    assert.equal(endedBadgeEl.textContent, 'Time remaining');
    assert.equal(endedBadgeEl.hidden, false);
  `, ctx);
  ctx.now = 6300;
  vm.runInContext(`
    renderCountdown();
    assert.equal(cdDaysEl.textContent, '29');
    assert.equal(cdHoursEl.textContent, '23');
    assert.equal(cdMinutesEl.textContent, '59');
    assert.equal(cdSecondsEl.textContent, '59');
    applyServerClock(2, false, false, 'active', false, 100);
    assert.equal(cdSecondsEl.textContent, '02');
  `, ctx);
  ctx.now = 9300;
  vm.runInContext(`
    renderCountdown();
    assert.equal(eventEnded, true);
    assert.equal(refreshes, 1);
    assert.equal(cdSecondsEl.textContent, '00');
  `, ctx);
  console.log(`PASS: ${page} elapsed timer, upcoming start and dated countdown`);
}
