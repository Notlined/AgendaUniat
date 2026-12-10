<?php
require_once __DIR__ . '/../src/bootstrap.php';
?><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Agenda Uniateneu</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
  <div id="authScreen" class="auth-screen hidden">
    <form id="authForm" class="auth-card">
      <div class="brand"><span class="brand-mark">A</span><div><strong>Agenda</strong><small>Uniateneu</small></div></div>
      <h1 id="authTitle">Entrar</h1>
      <label class="field hidden" id="nameField">Nome<input id="name" autocomplete="name"></label>
      <label class="field">E-mail<input id="email" type="email" required autocomplete="email"></label>
      <label class="field">Senha<input id="password" type="password" required minlength="6" autocomplete="current-password"></label>
      <p id="authError" class="error"></p>
      <button class="primary" type="submit" id="authSubmit">Entrar</button>
      <button type="button" class="link-button" id="toggleAuth">Criar uma conta</button>
    </form>
  </div>

  <div id="app" class="app hidden">
    <aside class="sidebar">
      <div class="brand"><span class="brand-mark">A</span><div><strong>Agenda</strong><small id="userEmail"></small></div></div>
      <button id="newEvent" class="primary full">+ Novo evento</button>
      <nav>
        <button class="nav active" data-view="month"><span>▦</span> Calendário</button>
        <button class="nav" id="notificationsButton"><span>●</span> Notificações <b id="notificationCount">0</b></button>
      </nav>
      <button id="logout" class="logout">Sair</button>
    </aside>

    <main class="main">
      <header class="topbar">
        <div>
          <p class="eyebrow">Minha agenda</p>
          <h1 id="monthTitle"></h1>
        </div>
        <div class="calendar-actions">
          <button id="prevMonth" aria-label="Mês anterior">‹</button>
          <button id="today">Hoje</button>
          <button id="nextMonth" aria-label="Próximo mês">›</button>
        </div>
      </header>
      <section class="calendar">
        <div class="weekdays"><span>Dom</span><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span></div>
        <div id="calendarGrid" class="calendar-grid"></div>
      </section>
    </main>
  </div>

  <div id="eventModal" class="modal hidden">
    <form id="eventForm" class="modal-card">
      <input type="hidden" id="eventId">
      <div class="modal-header"><h2 id="eventModalTitle">Novo evento</h2><button type="button" class="icon-button" data-close>×</button></div>
      <label class="field">Título<input id="eventTitle" required maxlength="180"></label>
      <div class="form-row">
        <label class="field">Início<input id="eventStart" type="datetime-local" required></label>
        <label class="field">Fim<input id="eventEnd" type="datetime-local" required></label>
      </div>
      <label class="field">Local<input id="eventLocation" maxlength="255"></label>
      <label class="field">Descrição<textarea id="eventDescription" rows="3"></textarea></label>
      <label class="field">Cor<input id="eventColor" type="color" value="#4f46e5"></label>

      <section id="participantsSection" class="participants hidden">
        <h3>Participantes</h3>
        <div class="form-row participant-row">
          <input id="participantEmail" type="email" placeholder="nome@email.com">
          <select id="participantRole"><option value="viewer">Pode visualizar</option><option value="editor">Pode editar</option></select>
          <button type="button" id="addParticipant" class="secondary">Adicionar</button>
        </div>
      </section>
      <p id="eventError" class="error"></p>
      <div class="modal-actions">
        <button type="button" id="deleteEvent" class="danger hidden">Excluir</button>
        <button type="submit" class="primary">Salvar</button>
      </div>
    </form>
  </div>

  <div id="notificationsModal" class="modal hidden">
    <section class="modal-card small">
      <div class="modal-header"><h2>Notificações</h2><button type="button" class="icon-button" data-close>×</button></div>
      <div id="notificationList"></div>
    </section>
  </div>

  <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">window.CSRF = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
  <script src="assets/js/app.js"></script>
</body>
</html>
