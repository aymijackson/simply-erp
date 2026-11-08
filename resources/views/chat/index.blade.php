@extends('layouts.master')

@section('title', 'Chat')

@push('styles')
<style>
  .chat-shell { height: calc(100vh - 180px); min-height: 480px; }
  .chat-conv-list { overflow-y: auto; height: 100%; border-right: 1px solid #e3e6f0; }
  .chat-conv-item { cursor: pointer; border-bottom: 1px solid #f0f0f0; }
  .chat-conv-item:hover, .chat-conv-item.active { background: #f4f6f9; }
  .chat-conv-item .conv-name { font-weight: 600; }
  .chat-conv-item .conv-preview { font-size: .8rem; color: #888; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px; }
  .chat-messages { overflow-y: auto; flex: 1 1 auto; background: #f8f9fc; }
  .chat-bubble { max-width: 70%; padding: .5rem .75rem; border-radius: .75rem; margin-bottom: .5rem; }
  .chat-bubble.mine { background: #2e5339; color: #fff; margin-left: auto; }
  .chat-bubble.theirs { background: #fff; border: 1px solid #e3e6f0; }
  .chat-bubble .meta { font-size: .7rem; opacity: .7; margin-top: .15rem; }
  .chat-empty-state { display:flex; align-items:center; justify-content:center; height:100%; color:#999; }
</style>
@endpush

@section('content')
<div class="container-fluid">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h3 text-primary mb-0">Chat</h1>
      <small class="text-muted">Org-wide messaging &mdash; updates automatically every few seconds</small>
    </div>
    <div class="d-flex gap-2">
      <button id="btnNewDirect" class="btn btn-outline-primary btn-sm"><i class="fas fa-user me-1"></i> New Message</button>
      <button id="btnNewGroup" class="btn btn-outline-secondary btn-sm"><i class="fas fa-users me-1"></i> New Group</button>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-body p-0">
      <div class="d-flex chat-shell">
        <div class="chat-conv-list" style="width: 300px; flex-shrink: 0;">
          <div id="convList"></div>
        </div>
        <div class="d-flex flex-column flex-grow-1">
          <div id="chatHeader" class="p-3 border-bottom fw-bold d-none"></div>
          <div id="chatMessages" class="chat-messages p-3 d-none"></div>
          <div id="chatEmptyState" class="chat-empty-state flex-grow-1">Select a conversation, or start a new one</div>
          <div id="chatInputRow" class="p-2 border-top d-none">
            <form id="chatSendForm" class="d-flex gap-2">
              <input type="text" id="chatInput" class="form-control" placeholder="Type a message…" maxlength="5000" autocomplete="off">
              <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i></button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

{{-- New Direct Message Modal --}}
<div class="modal fade" id="newDirectModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">New Message</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label">Send to</label>
        <select id="directUserPicker" class="form-select" style="width:100%"></select>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button id="btnStartDirect" class="btn btn-primary">Start Chat</button>
      </div>
    </div>
  </div>
</div>

{{-- New Group Modal --}}
<div class="modal fade" id="newGroupModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">New Group Chat</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label">Group name</label>
        <input type="text" id="groupName" class="form-control mb-3" maxlength="255">
        <label class="form-label">Participants</label>
        <select id="groupUserPicker" class="form-select" style="width:100%" multiple></select>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button id="btnStartGroup" class="btn btn-primary">Create Group</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  const CSRF = $('meta[name="csrf-token"]').attr('content');
  const URLS = {
    conversations: @json(route('admin.chat.conversations.index')),
    direct: @json(route('admin.chat.conversations.direct')),
    group: @json(route('admin.chat.conversations.group')),
    usersSelect2: @json(route('admin.chat.users.select2')),
    messages: id => @json(route('admin.chat.messages.index', ['conversation' => '__ID__'])).replace('__ID__', id),
    send: id => @json(route('admin.chat.messages.store', ['conversation' => '__ID__'])).replace('__ID__', id),
    read: id => @json(route('admin.chat.conversations.read', ['conversation' => '__ID__'])).replace('__ID__', id),
  };

  let activeConversationId = null;
  let lastMessageId = 0;
  let convPollTimer = null;
  let msgPollTimer = null;

  function escapeHtml(s) {
    return $('<div>').text(s ?? '').html();
  }

  function timeLabel(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    return d.toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
  }

  function renderConvList(conversations) {
    const $list = $('#convList').empty();
    if (!conversations.length) {
      $list.append('<div class="p-3 text-muted small">No conversations yet.</div>');
      return;
    }
    conversations.forEach(c => {
      const active = c.id === activeConversationId ? 'active' : '';
      const unreadBadge = c.unread_count > 0 ? `<span class="badge bg-danger rounded-pill ms-1">${c.unread_count}</span>` : '';
      const icon = c.type === 'group' ? '<i class="fas fa-users me-1 text-muted"></i>' : '<i class="fas fa-user me-1 text-muted"></i>';
      $list.append(`
        <div class="chat-conv-item p-2 px-3 ${active}" data-id="${c.id}">
          <div class="d-flex justify-content-between align-items-start">
            <div class="conv-name">${icon}${escapeHtml(c.name)}</div>
            ${unreadBadge}
          </div>
          <div class="conv-preview">${escapeHtml(c.last_message || 'No messages yet')}</div>
        </div>
      `);
    });
  }

  function loadConversations() {
    $.get(URLS.conversations).done(res => renderConvList(res.conversations || []));
  }

  function appendMessage(m) {
    const side = m.is_mine ? 'mine' : 'theirs';
    const who = m.is_mine ? '' : `<div class="small fw-bold">${escapeHtml(m.sender_name)}</div>`;
    $('#chatMessages').append(`
      <div class="chat-bubble ${side}">
        ${who}
        <div>${escapeHtml(m.body)}</div>
        <div class="meta">${timeLabel(m.created_at)}</div>
      </div>
    `);
    lastMessageId = Math.max(lastMessageId, m.id);
  }

  function openConversation(id) {
    activeConversationId = id;
    lastMessageId = 0;
    clearInterval(msgPollTimer);

    $('#chatEmptyState').addClass('d-none');
    $('#chatHeader, #chatMessages, #chatInputRow').removeClass('d-none');
    $('#chatMessages').empty();
    $('.chat-conv-item').removeClass('active');
    $(`.chat-conv-item[data-id="${id}"]`).addClass('active');
    $('#chatHeader').text($(`.chat-conv-item[data-id="${id}"] .conv-name`).text().trim());

    $.get(URLS.messages(id)).done(res => {
      (res.messages || []).forEach(appendMessage);
      scrollToBottom();
      $.post(URLS.read(id), { _token: CSRF }).always(loadConversations);
    });

    msgPollTimer = setInterval(() => pollMessages(id), 3000);
  }

  function pollMessages(id) {
    if (id !== activeConversationId) return;
    $.get(URLS.messages(id), { after_id: lastMessageId }).done(res => {
      const msgs = res.messages || [];
      if (!msgs.length) return;
      msgs.forEach(appendMessage);
      scrollToBottom();
      $.post(URLS.read(id), { _token: CSRF }).always(loadConversations);
    });
  }

  function scrollToBottom() {
    const el = document.getElementById('chatMessages');
    el.scrollTop = el.scrollHeight;
  }

  $(document).on('click', '.chat-conv-item', function () {
    openConversation(parseInt($(this).data('id'), 10));
  });

  $('#chatSendForm').on('submit', function (e) {
    e.preventDefault();
    if (!activeConversationId) return;
    const $input = $('#chatInput');
    const body = $input.val().trim();
    if (!body) return;
    $input.val('');

    $.post(URLS.send(activeConversationId), { _token: CSRF, body })
      .done(res => { appendMessage(res.message); scrollToBottom(); loadConversations(); })
      .fail(() => Swal.fire('Error', 'Message failed to send', 'error'));
  });

  // ---------- New direct message ----------
  $('#btnNewDirect').on('click', () => {
    $('#newDirectModal').modal('show');
  });

  $('#directUserPicker').select2({
    dropdownParent: $('#newDirectModal'),
    ajax: {
      url: URLS.usersSelect2,
      dataType: 'json',
      delay: 200,
      data: params => ({ q: params.term }),
      processResults: data => ({ results: data.results }),
    },
    minimumInputLength: 1,
  });

  $('#btnStartDirect').on('click', () => {
    const userId = $('#directUserPicker').val();
    if (!userId) return;
    $.post(URLS.direct, { _token: CSRF, user_id: userId })
      .done(res => {
        $('#newDirectModal').modal('hide');
        loadConversations();
        setTimeout(() => openConversation(res.id), 200);
      })
      .fail(() => Swal.fire('Error', 'Could not start chat', 'error'));
  });

  // ---------- New group ----------
  $('#btnNewGroup').on('click', () => {
    $('#newGroupModal').modal('show');
  });

  $('#groupUserPicker').select2({
    dropdownParent: $('#newGroupModal'),
    ajax: {
      url: URLS.usersSelect2,
      dataType: 'json',
      delay: 200,
      data: params => ({ q: params.term }),
      processResults: data => ({ results: data.results }),
    },
    minimumInputLength: 1,
  });

  $('#btnStartGroup').on('click', () => {
    const name = $('#groupName').val().trim();
    const userIds = $('#groupUserPicker').val();
    if (!name || !userIds || !userIds.length) {
      Swal.fire('Missing info', 'Enter a group name and pick at least one participant', 'warning');
      return;
    }
    $.post(URLS.group, { _token: CSRF, name, user_ids: userIds })
      .done(res => {
        $('#newGroupModal').modal('hide');
        $('#groupName').val('');
        $('#groupUserPicker').val(null).trigger('change');
        loadConversations();
        setTimeout(() => openConversation(res.id), 200);
      })
      .fail(() => Swal.fire('Error', 'Could not create group', 'error'));
  });

  loadConversations();
  convPollTimer = setInterval(loadConversations, 5000);

  const openId = new URLSearchParams(window.location.search).get('open');
  if (openId) {
    setTimeout(() => openConversation(parseInt(openId, 10)), 300);
  }
})();
</script>
@endpush
