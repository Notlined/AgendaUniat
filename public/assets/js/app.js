const $ = (id) => document.getElementById(id);
let current = new Date();
let events = [];
let authMode = 'login';
let monthRequest;

async function api(action, options = {}) {
  const method = options.method || 'GET';
  const headers = {'X-CSRF-Token': window.CSRF};
  let body;
  if (options.body) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(options.body);
  }
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}${options.query || ''}`, {method, headers, body, credentials:'same-origin'});
  let data;
  try { data = await response.json(); } catch (_) { data = {error:'Resposta inválida do servidor'}; }
  if (!response.ok) throw new Error(data.error || 'Erro na operação');
  return data;
}

function fmtLocal(date) {
  const d = new Date(date);
  const pad = (n) => String(n).padStart(2,'0');
  return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function setModal(id, show) { $(id).classList.toggle('hidden', !show); }

async function boot() {
  try {
    const me = await api('me');
    if (me.user) showApp(me.user); else showAuth();
  } catch (_) { showAuth(); }

  const invite = new URLSearchParams(location.search).get('invite');
  if (invite) {
    try {
      await api('invite-accept', {method:'POST', body:{token:invite}});
      alert('Convite aceito.');
      history.replaceState({}, '', 'index.php');
      boot();
    } catch (error) { alert(error.message); }
  }
}

function showAuth() {
  $('authScreen').classList.remove('hidden');
  $('app').classList.add('hidden');
}

function showApp(user) {
  $('authScreen').classList.add('hidden');
  $('app').classList.remove('hidden');
  $('userEmail').textContent = user.email;
  renderCalendar();
  loadNotifications();
}

$('toggleAuth').onclick = () => {
  authMode = authMode === 'login' ? 'register' : 'login';
  $('authTitle').textContent = authMode === 'login' ? 'Entrar' : 'Criar conta';
  $('authSubmit').textContent = authMode === 'login' ? 'Entrar' : 'Criar conta';
  $('toggleAuth').textContent = authMode === 'login' ? 'Criar uma conta' : 'Já tenho uma conta';
  $('nameField').classList.toggle('hidden', authMode === 'login');
};

$('authForm').onsubmit = async (event) => {
  event.preventDefault();
  $('authError').textContent = '';
  try {
    const body = {email:$('email').value, password:$('password').value};
    if (authMode === 'register') body.name = $('name').value;
    const result = await api(authMode, {method:'POST', body});
    showApp(result.user);
  } catch (error) { $('authError').textContent = error.message; }
};

$('logout').onclick = async () => {
  await api('logout', {method:'POST'});
  location.reload();
};

async function renderCalendar() {
  const year = current.getFullYear();
  const month = current.getMonth();
  $('monthTitle').textContent = current.toLocaleDateString('pt-BR', {month:'long', year:'numeric'});

  const first = new Date(year, month, 1);
  const start = new Date(year, month, 1 - first.getDay());
  const end = new Date(year, month + 1, 0);
  const total = 42;
  const grid = $('calendarGrid');
  grid.innerHTML = '';

  const from = new Date(start); from.setHours(0,0,0,0);
  const to = new Date(start); to.setDate(to.getDate()+total); to.setHours(23,59,59,999);
  const query = `&from=${encodeURIComponent(fmtLocal(from))}&to=${encodeURIComponent(fmtLocal(to))}`;

  try {
    const result = await api('events', {query});
    events = result.events;
  } catch (error) {
    $('monthTitle').textContent += ' — ' + error.message;
    events = [];
  }

  for (let i=0;i<total;i++) {
    const date = new Date(start); date.setDate(start.getDate()+i);
    const day = document.createElement('div');
    day.className = 'day';
    if (date.getMonth() !== month) day.classList.add('outside');
    if (date.toDateString() === new Date().toDateString()) day.classList.add('today');
    day.innerHTML = `<div class="day-number">${date.getDate()}</div>`;
    day.onclick = () => openNewEvent(date);

    const dayKey = `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
    events.filter(e => e.start_at.slice(0,10) === dayKey).forEach(e => {
      const chip = document.createElement('button');
      chip.className = 'event-chip';
      chip.style.background = e.color || '#4f46e5';
      chip.textContent = e.title;
      chip.onclick = (ev) => {ev.stopPropagation(); openEvent(e);};
      day.appendChild(chip);
    });
    grid.appendChild(day);
  }
}

$('prevMonth').onclick = () => {current.setMonth(current.getMonth()-1); renderCalendar();};
$('nextMonth').onclick = () => {current.setMonth(current.getMonth()+1); renderCalendar();};
$('today').onclick = () => {current = new Date(); renderCalendar();};
$('newEvent').onclick = () => openNewEvent(new Date());

function openNewEvent(date) {
  $('eventId').value = '';
  $('eventModalTitle').textContent = 'Novo evento';
  $('eventTitle').value = '';
  $('eventLocation').value = '';
  $('eventDescription').value = '';
  $('eventColor').value = '#4f46e5';
  const start = new Date(date); start.setHours(9,0,0,0);
  const end = new Date(start); end.setHours(10,0,0,0);
  $('eventStart').value = fmtLocal(start);
  $('eventEnd').value = fmtLocal(end);
  $('deleteEvent').classList.add('hidden');
  $('participantsSection').classList.add('hidden');
  $('eventError').textContent = '';
  setModal('eventModal', true);
}

function openEvent(event) {
  if (!event.can_edit) {
    alert('Este evento é somente para visualização.');
    return;
  }
  $('eventId').value = event.id;
  $('eventModalTitle').textContent = 'Editar evento';
  $('eventTitle').value = event.title;
  $('eventLocation').value = event.location || '';
  $('eventDescription').value = event.description || '';
  $('eventColor').value = event.color || '#4f46e5';
  $('eventStart').value = fmtLocal(event.start_at.replace(' ', 'T'));
  $('eventEnd').value = fmtLocal(event.end_at.replace(' ', 'T'));
  $('deleteEvent').classList.remove('hidden');
  $('participantsSection').classList.remove('hidden');
  $('eventError').textContent = '';
  setModal('eventModal', true);
}

document.querySelectorAll('[data-close]').forEach(button => button.onclick = () => {
  setModal('eventModal', false); setModal('notificationsModal', false);
});

$('eventForm').onsubmit = async (event) => {
  event.preventDefault();
  $('eventError').textContent = '';
  try {
    await api('event-save', {method:'POST', body:{
      id:$('eventId').value,
      title:$('eventTitle').value,
      start_at:$('eventStart').value,
      end_at:$('eventEnd').value,
      location:$('eventLocation').value,
      description:$('eventDescription').value,
      color:$('eventColor').value
    }});
    setModal('eventModal', false);
    renderCalendar();
  } catch (error) { $('eventError').textContent = error.message; }
};

$('deleteEvent').onclick = async () => {
  if (!confirm('Excluir este evento?')) return;
  try {
    await api('event-delete', {method:'POST', body:{id:$('eventId').value}});
    setModal('eventModal', false);
    renderCalendar();
  } catch (error) { $('eventError').textContent = error.message; }
};

$('addParticipant').onclick = async () => {
  try {
    await api('participants', {method:'POST', body:{event_id:$('eventId').value,email:$('participantEmail').value,role:$('participantRole').value}});
    $('participantEmail').value = '';
    alert('Convite enviado.');
  } catch (error) { $('eventError').textContent = error.message; }
};

async function loadNotifications() {
  try {
    const result = await api('notifications');
    const unread = result.notifications.filter(n => !n.is_read).length;
    $('notificationCount').textContent = unread;
  } catch (_) {}
}

$('notificationsButton').onclick = async () => {
  setModal('notificationsModal', true);
  const result = await api('notifications');
  $('notificationList').innerHTML = result.notifications.map(n => `<article class="notification-item ${n.is_read?'':'unread'}" data-id="${n.id}">${n.message}<br><small>${n.created_at}</small></article>`).join('') || '<p>Não há notificações.</p>';
  document.querySelectorAll('.notification-item.unread').forEach(async item => {
    await api('notification-read', {method:'POST', body:{id:item.dataset.id}});
  });
  $('notificationCount').textContent = '0';
};

boot();
