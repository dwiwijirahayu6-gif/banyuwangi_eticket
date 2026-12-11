const $ = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const rp = n => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
const msg = (el, text, ok) => $(el).innerHTML = `<div class="msg ${ok ? 'ok' : 'err'}">${esc(text)}</div>`;
const badge = s => `<span class="badge ${esc(s)}">${esc(s)}</span>`;
const imgUrl = p => !p ? '' : (/^https?:/.test(p) ? p : '/' + String(p).replace(/^\/+/, ''));

// ---------- Tab ----------
document.querySelectorAll('nav button').forEach(b => b.onclick = () => {
  document.querySelectorAll('nav button').forEach(x => x.classList.remove('active'));
  b.classList.add('active');
  ['dest', 'book', 'staff'].forEach(id => $(id).classList.toggle('hide', id !== b.dataset.tab));
});

// ---------- Destinasi & pemesanan ----------
let destinations = [];
async function loadDest() {
  try {
    destinations = (await Api.destinations()).data || [];
    $('destList').innerHTML = destinations.map(d => `
      <div class="card">
        ${d.image ? `<img class="cover" src="${esc(imgUrl(d.image))}" alt="${esc(d.name)}" onerror="this.remove()">` : ''}
        <div class="body"><h3>${esc(d.name)}</h3>
          <div class="muted">${esc(d.location)} · ${esc(d.operating_hours || '')}</div>
          <p>${esc(d.description)}</p>
          <button class="btn" onclick="openDest(${d.id})">Pesan Tiket</button>
        </div>
      </div>`).join('') || 'Belum ada data.';
  } catch (e) { msg('destList', 'Gagal memuat: ' + e.message, false); }
}
async function openDest(id) {
  const d = destinations.find(x => x.id === id);
  $('destList').classList.add('hide');
  $('destDetail').classList.remove('hide');
  $('destDetail').innerHTML = 'Memuat jenis tiket...';
  try {
    const types = (await Api.ticketTypes(id)).data || [];
    const today = new Date().toISOString().slice(0, 10);
    $('destDetail').innerHTML = `
      <button class="btn link" onclick="closeDest()">← Kembali</button>
      <div class="card"><h3>${esc(d.name)}</h3><div class="muted">${esc(d.location)}</div>
        <p>${esc(d.description)}</p></div>
      <div class="card"><b>Pilih tiket</b>
        ${types.map(t => `<div class="row"><div><div>${esc(t.name)}</div>
          <div class="muted">${rp(t.price)}</div></div>
          <input type="number" min="0" max="10" value="0" data-type="${t.id}"></div>`).join('')
          || '<div class="muted">Belum ada tiket tersedia.</div>'}
        <input id="bDate" type="date" min="${today}" value="${today}">
        <input id="bName" placeholder="Nama lengkap">
        <input id="bEmail" type="email" placeholder="Email">
        <input id="bPhone" type="tel" placeholder="No. HP (08xxxxxxxxxx)">
        <button class="btn green" onclick="submitBooking(${id})">Buat Pesanan</button>
      </div>
      <div id="bookMsg"></div>`;
  } catch (e) { msg('destDetail', 'Gagal memuat tiket: ' + e.message, false); }
}
function closeDest() {
  $('destDetail').classList.add('hide');
  $('destList').classList.remove('hide');
}

async function submitBooking(destId) {
  const quantities = {};
  document.querySelectorAll('[data-type]').forEach(i => {
    const q = parseInt(i.value, 10) || 0;
    if (q > 0) quantities[i.dataset.type] = q;
  });
  try {
    const j = await Api.createBooking({
      destination_id: destId, visit_date: $('bDate').value, customer_name: $('bName').value,
      customer_email: $('bEmail').value, customer_phone: $('bPhone').value, quantities,
    });
    const b = j.data.booking, p = j.data.payment;
    $('bookMsg').innerHTML = `<div class="card"><div class="msg ok">Pesanan dibuat. Simpan kode & email ini.</div>
      <h3>${esc(b.booking_code)}</h3>
      <div>Total: <b>${rp(b.total_amount)}</b> ${badge(b.status)}</div>
      <div class="muted">Bayar sebelum: ${esc(new Date(b.expires_at).toLocaleString('id-ID'))}</div>
      <div class="muted">Ref. pembayaran: ${esc(p.payment_reference)} (${esc(p.status)})</div></div>`;
    $('bookCode').value = b.booking_code;
    $('bookEmail').value = b.customer_email;
  } catch (e) { msg('bookMsg', e.message, false); }
}

// ---------- Cek booking ----------
$('btnBook').onclick = async () => {
  const code = $('bookCode').value.trim(), email = $('bookEmail').value.trim();
  if (!code || !email) return msg('bookResult', 'Isi kode booking dan email.', false);
  try {
    const d = (await Api.booking(code, email)).data;
    const b = d.booking;
    $('bookResult').innerHTML = `
      <div class="card"><h3>${esc(b.booking_code)}</h3>${badge(b.status)}
        <p>${esc(b.customer_name)}<br><span class="muted">Kunjungan: ${esc(b.visit_date)}</span></p>
        <b>${rp(b.total_amount)}</b>
        ${d.payment ? `<div class="muted">Pembayaran: ${esc(d.payment.status)} · ${esc(d.payment.payment_reference)}</div>` : ''}</div>
      ${d.tickets.length ? '<div class="card"><b>Tiket digital</b>' + d.tickets.map(t =>
        `<div class="row"><span>${esc(t.ticket_code)}</span>${badge(t.status)}</div>`).join('') + '</div>' : ''}`;
  } catch (e) { msg('bookResult', e.status === 404 ? 'Booking tidak ditemukan / email tidak cocok.' : e.message, false); }
};

// ---------- Petugas ----------
const OFFICER_ROLES = ['tenant_admin', 'field_officer'];
const tok = () => sessionStorage.getItem('token');

function refreshStaff() {
  const logged = !!tok();
  $('loginBox').classList.toggle('hide', logged);
  $('staffBox').classList.toggle('hide', !logged);
  $('staffInfo').textContent = logged ? 'Masuk sebagai ' + sessionStorage.getItem('name') : '';
  if (sessionStorage.getItem('tenant_id')) $('tenantId').value = sessionStorage.getItem('tenant_id');
}

$('btnLogin').onclick = async () => {
  try {
    const { token, user } = (await Api.login($('email').value, $('password').value)).data;
    if (!OFFICER_ROLES.includes(user.role)) {
      await Api.logout(token).catch(() => {});
      return msg('staffMsg', 'Akun ini tidak memiliki akses petugas.', false);
    }
    sessionStorage.setItem('token', token);
    sessionStorage.setItem('name', user.name);
    if (user.tenant_id) sessionStorage.setItem('tenant_id', user.tenant_id);
    $('password').value = '';
    $('staffMsg').innerHTML = '';
    refreshStaff();
  } catch (e) { msg('staffMsg', e.message, false); }
};

$('btnLogout').onclick = async () => {
  await Api.logout(tok()).catch(() => {});
  sessionStorage.clear();
  $('ticketResult').innerHTML = '';
  refreshStaff();
};

async function cariTiket() {
  const tenant = $('tenantId').value.trim(), code = $('ticketCode').value.trim();
  if (!tenant || !code) return msg('ticketResult', 'Isi Tenant ID dan kode.', false);
  try {
    const list = (await Api.searchTickets(tok(), tenant, code)).data || [];
    $('ticketResult').innerHTML = list.map(t => `
      <div class="card"><h3>${esc(t.ticket_code)}</h3> ${badge(t.status)}
        <div class="muted">${esc(t.ticket_type || '')} · Kunjungan ${esc(t.visit_date)}</div>
        <div class="muted">Booking ${esc(t.booking?.booking_code)} (${esc(t.booking?.booking_status)})</div>
        ${t.verified_by ? `<div class="muted">Diverifikasi: ${esc(t.verified_by)}</div>` : ''}
        ${t.status === 'issued' ? `<button class="btn green" onclick="verifikasi('${esc(tenant)}', ${t.id})">Verifikasi (Check-in)</button>` : ''}
      </div>`).join('') || '<div class="msg err">Tiket tidak ditemukan.</div>';
  } catch (e) {
    if (e.status === 401) { sessionStorage.clear(); refreshStaff(); }
    msg('ticketResult', e.status === 403 ? 'Anda tidak punya akses ke tenant ini.' : e.message, false);
  }
}
$('btnSearch').onclick = cariTiket;

async function verifikasi(tenant, id) {
  try {
    const j = await Api.verifyTicket(tok(), tenant, id);
    msg('staffMsg', j.message, true);
    cariTiket();
  } catch (e) { msg('staffMsg', e.message, false); }
}

loadDest();
refreshStaff();