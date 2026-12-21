// Escape text for insertion into HTML. Everything that comes from the gateway
// log (call signs, text messages) is untrusted: it arrives over RF or from
// the reflector.
function esc(s) {
  return String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

// QRZ link for a call sign, using only its base part (no suffix or module)
function qrzLink(call) {
  const base = String(call ?? '').replace(/[^A-Za-z0-9].*$/, '');
  if (!base) return esc(call);
  return `<a href="https://www.qrz.com/db/${encodeURIComponent(base)}" target="_blank" rel="noopener">${esc(call)}</a>`;
}

// On pages with a table that fills the window (body.fit-page: the dashboard
// and Messaging), size the table's card to a whole number of rows, so the
// last one shown is never cut off; the rest scroll. The rows are stretched
// a little to fill the card exactly. Only while the card fills
// the window's height (not on phones, where the page scrolls).
function fitRows() {
  if (!document.querySelector('.fit-table')) return;
  // The scrolling part, and the card around it with the title
  const card = document.querySelector('.fit-table').closest('.table-scroll');
  const panel = card.closest('.table-panel');
  const head = document.querySelector('.fit-table thead');
  const row = document.querySelector('.fit-table tbody tr');
  card.style.height = '';
  card.style.flex = '';
  panel.style.flex = '';
  card.style.setProperty('--row-extra', '0px');
  if (!row || getComputedStyle(document.querySelector('.main')).display !== 'flex') return;
  const headH = head.getBoundingClientRect().height;
  // Rows scrolled to stop just below the header, which stays on top
  card.style.scrollPaddingTop = headH + 'px';
  const pad = parseFloat(getComputedStyle(card).paddingBottom) + card.offsetHeight - card.clientHeight;
  const free = card.clientHeight - headH - parseFloat(getComputedStyle(card).paddingBottom);
  // As many rows from the top as fit, by their real heights (a text message
  // can wrap onto two lines)
  const rows = [...document.querySelectorAll('.fit-table tbody tr')];
  let used = 0, n = 0;
  for (const r of rows) {
    const h = r.getBoundingClientRect().height;
    if (n > 0 && used + h > free + 0.5) break;
    used += h;
    n++;
  }
  if (n === rows.length) return; // everything fits: no scrolling, natural height
  // What is left, less than a row, is shared out among the rows shown, a
  // pixel or two each, so the table fills the space exactly and the page
  // keeps its small fixed gaps at the top and bottom
  const extra = (free - used) / n;
  card.style.setProperty('--row-extra', extra + 'px');
  card.style.flex = '0 0 auto';
  panel.style.flex = '0 0 auto';
  card.style.height = (headH + used + extra * n + pad) + 'px';
}
window.addEventListener('resize', fitRows);
