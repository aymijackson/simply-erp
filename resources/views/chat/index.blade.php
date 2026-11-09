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
  .chat-bubble-row { display:flex; align-items:flex-end; gap:.35rem; margin-bottom: .5rem; }
  .chat-bubble-row.mine { justify-content: flex-end; }
  .chat-bubble { max-width: 70%; padding: .5rem .75rem; border-radius: .75rem; }
  .chat-bubble.mine { background: #2e5339; color: #fff; }
  .chat-bubble.theirs { background: #fff; border: 1px solid #e3e6f0; }
  .chat-bubble.deleted { opacity: .6; font-style: italic; }
  .chat-bubble .meta { font-size: .7rem; opacity: .7; margin-top: .15rem; }
  .chat-bubble-actions { opacity: 0; transition: opacity .1s; display:flex; gap:.25rem; }
  .chat-bubble-row:hover .chat-bubble-actions { opacity: 1; }
  .chat-bubble-actions button { border:none; background:none; color:#888; font-size:.75rem; cursor:pointer; padding:.1rem .25rem; }
  .chat-bubble-actions button:hover { color:#333; }
  .chat-typing-indicator { font-size: .8rem; color: #888; font-style: italic; padding: .25rem .75rem; min-height: 1.5rem; }
  .chat-seen-label { font-size: .7rem; color: #888; text-align: right; padding: 0 .75rem .5rem; }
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
          <div id="chatSeenLabel" class="chat-seen-label d-none"></div>
          <div id="chatTypingIndicator" class="chat-typing-indicator d-none"></div>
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
    typing: id => @json(route('admin.chat.conversations.typing', ['conversation' => '__ID__'])).replace('__ID__', id),
    updateMsg: (cid, mid) => @json(route('admin.chat.messages.update', ['conversation' => '__CID__', 'message' => '__MID__'])).replace('__CID__', cid).replace('__MID__', mid),
    destroyMsg: (cid, mid) => @json(route('admin.chat.messages.destroy', ['conversation' => '__CID__', 'message' => '__MID__'])).replace('__CID__', cid).replace('__MID__', mid),
  };

  let activeConversationId = null;
  let activeConversationType = 'direct';
  let lastMessageId = 0;
  let lastMineId = 0;
  let convPollTimer = null;
  let msgPollTimer = null;
  let lastTypingPingAt = 0;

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
        <div class="chat-conv-item p-2 px-3 ${active}" data-id="${c.id}" data-type="${c.type}">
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

  function bubbleInnerHtml(m) {
    const who = m.is_mine ? '' : `<div class="small fw-bold">${escapeHtml(m.sender_name)}</div>`;
    if (m.is_deleted) {
      return `${who}<div class="chat-bubble-body">This message was deleted</div><div class="meta">${timeLabel(m.created_at)}</div>`;
    }
    const editedTag = m.edited_at ? ' <span class="meta">(edited)</span>' : '';
    return `${who}<div class="chat-bubble-body">${escapeHtml(m.body)}</div><div class="meta">${timeLabel(m.created_at)}${editedTag}</div>`;
  }

  function appendMessage(m) {
    // Idempotency guard: a slow initial load racing the first poll tick (or
    // an in-flight poll racing an optimistic send-append) can otherwise
    // hand the same message to appendMessage twice, duplicating it in the
    // DOM even though lastMessageId bookkeeping is correct.
    if ($(`.chat-bubble-row[data-msg-id="${m.id}"]`).length) {
      lastMessageId = Math.max(lastMessageId, m.id);
      if (m.is_mine) lastMineId = Math.max(lastMineId, m.id);
      return;
    }

    const side = m.is_mine ? 'mine' : 'theirs';
    const deletedClass = m.is_deleted ? ' deleted' : '';
    const actions = (m.is_mine && !m.is_deleted) ? `
      <div class="chat-bubble-actions">
        <button type="button" class="msg-edit-btn" title="Edit"><i class="fas fa-pen"></i></button>
        <button type="button" class="msg-delete-btn" title="Delete"><i class="fas fa-trash"></i></button>
      </div>` : '';

    $('#chatMessages').append(`
      <div class="chat-bubble-row ${side}" data-msg-id="${m.id}" data-created-at="${m.created_at}">
        ${m.is_mine ? actions : ''}
        <div class="chat-bubble ${side}${deletedClass}">${bubbleInnerHtml(m)}</div>
        ${!m.is_mine ? actions : ''}
      </div>
    `);
    lastMessageId = Math.max(lastMessageId, m.id);
    if (m.is_mine) lastMineId = Math.max(lastMineId, m.id);
  }

  function updateMessageBubble(m) {
    const $row = $(`.chat-bubble-row[data-msg-id="${m.id}"]`);
    if (!$row.length) return;
    m.created_at = m.created_at || $row.data('created-at');
    m.sender_name = m.sender_name || 'You';
    $row.find('.chat-bubble').toggleClass('deleted', !!m.is_deleted).html(bubbleInnerHtml(m));
    if (m.is_deleted) $row.find('.chat-bubble-actions').remove();
  }

  function renderTyping(names) {
    if (!names || !names.length) {
      $('#chatTypingIndicator').addClass('d-none').text('');
      return;
    }
    const label = names.length === 1 ? `${names[0]} is typing…` : `${names.join(', ')} are typing…`;
    $('#chatTypingIndicator').removeClass('d-none').text(label);
  }

  function renderSeenLabel(readReceipts) {
    if (!lastMineId || !readReceipts || !readReceipts.length) {
      $('#chatSeenLabel').addClass('d-none').text('');
      return;
    }
    const seenBy = readReceipts.filter(r => (r.last_read_message_id || 0) >= lastMineId).map(r => r.name).filter(Boolean);
    if (!seenBy.length) {
      $('#chatSeenLabel').addClass('d-none').text('');
      return;
    }
    const label = activeConversationType === 'group' ? `Seen by ${seenBy.join(', ')}` : 'Seen';
    $('#chatSeenLabel').removeClass('d-none').text(label);
  }

  function openConversation(id) {
    activeConversationId = id;
    activeConversationType = $(`.chat-conv-item[data-id="${id}"]`).data('type') || 'direct';
    lastMessageId = 0;
    lastMineId = 0;
    clearInterval(msgPollTimer);

    $('#chatEmptyState').addClass('d-none');
    $('#chatHeader, #chatMessages, #chatInputRow').removeClass('d-none');
    $('#chatMessages').empty();
    $('.chat-conv-item').removeClass('active');
    $(`.chat-conv-item[data-id="${id}"]`).addClass('active');
    $('#chatHeader').text($(`.chat-conv-item[data-id="${id}"] .conv-name`).text().trim());

    $.get(URLS.messages(id)).done(res => {
      if (id !== activeConversationId) return; // switched away before this resolved

      (res.messages || []).forEach(appendMessage);
      scrollToBottom();
      renderTyping(res.typing_users);
      renderSeenLabel(res.read_receipts);
      $.post(URLS.read(id), { _token: CSRF }).always(loadConversations);

      // Only start polling once the initial load has set lastMessageId -
      // starting the interval immediately let a slow initial load lose the
      // race to the first poll tick, which would then run with
      // lastMessageId still at 0 and re-fetch (and re-append) the entire
      // history on top of what the initial load had just rendered.
      clearInterval(msgPollTimer);
      msgPollTimer = setInterval(() => pollMessages(id), 3000);
    });
  }

  function pollMessages(id) {
    if (id !== activeConversationId) return;
    $.get(URLS.messages(id), { after_id: lastMessageId }).done(res => {
      const msgs = res.messages || [];
      renderTyping(res.typing_users);
      renderSeenLabel(res.read_receipts);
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

  // Throttled "I'm typing" ping - at most once every 3s, only while a
  // conversation is open. The indicator on the other end expires itself
  // (see typingUsers() server-side) so no "stopped typing" event is needed.
  $('#chatInput').on('input', function () {
    if (!activeConversationId) return;
    const now = Date.now();
    if (now - lastTypingPingAt < 3000) return;
    lastTypingPingAt = now;
    $.post(URLS.typing(activeConversationId), { _token: CSRF });
  });

  $(document).on('click', '.msg-edit-btn', async function () {
    const $row = $(this).closest('.chat-bubble-row');
    const msgId = $row.data('msg-id');
    const currentText = $row.find('.chat-bubble-body').text();

    const { value: newBody, isConfirmed } = await Swal.fire({
      title: 'Edit message',
      input: 'textarea',
      inputValue: currentText,
      showCancelButton: true,
      confirmButtonText: 'Save',
    });
    if (!isConfirmed || !newBody || !newBody.trim() || newBody.trim() === currentText) return;

    $.ajax({
      url: URLS.updateMsg(activeConversationId, msgId),
      type: 'PUT',
      data: { _token: CSRF, body: newBody.trim() },
    })
      .done(res => updateMessageBubble({ id: msgId, is_mine: true, body: res.body, edited_at: res.edited_at }))
      .fail(() => Swal.fire('Error', 'Could not edit message', 'error'));
  });

  $(document).on('click', '.msg-delete-btn', async function () {
    const $row = $(this).closest('.chat-bubble-row');
    const msgId = $row.data('msg-id');

    const { isConfirmed } = await Swal.fire({
      title: 'Delete this message?',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Delete',
      confirmButtonColor: '#dc3545',
    });
    if (!isConfirmed) return;

    $.ajax({
      url: URLS.destroyMsg(activeConversationId, msgId),
      type: 'DELETE',
      data: { _token: CSRF },
    })
      .done(() => updateMessageBubble({ id: msgId, is_mine: true, is_deleted: true }))
      .fail(() => Swal.fire('Error', 'Could not delete message', 'error'));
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
