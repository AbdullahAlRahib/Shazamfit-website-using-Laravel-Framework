{{-- Floating Customer <-> Admin chat widget (bot + live-chat hybrid) --}}
<div id="szfChatLauncher" onclick="szfChatToggle()">
    <i class="bi bi-chat-dots-fill"></i>
    <span id="szfChatDot" class="szf-chat-dot" style="display:none"></span>
</div>

<div id="szfChatWindow" class="szf-chat-window">
    <div class="szf-chat-header">
        <div>
            <div class="szf-chat-title">💬 Shazam Fit Support</div>
            <div class="szf-chat-status" id="szfChatStatusLabel">🟢 Online</div>
        </div>
        <button type="button" class="szf-chat-close" onclick="szfChatToggle()">&times;</button>
    </div>

    <div class="szf-chat-body" id="szfChatBody"></div>

    <div class="szf-chat-quick" id="szfChatQuick">
        <button type="button" onclick="szfChatQuickSend('📦 Order Status')">📦 Order Status</button>
        <button type="button" onclick="szfChatQuickSend('🚚 Delivery Info')">🚚 Delivery Info</button>
        <button type="button" onclick="szfChatQuickSend('💳 Payment')">💳 Payment</button>
        <button type="button" onclick="szfChatQuickSend('📜 Return Policy')">📜 Return Policy</button>
        <button type="button" onclick="szfChatQuickSend('💰 Product Price')">💰 Product Price</button>
        <button type="button" onclick="szfChatQuickSend('📞 Contact')">📞 Contact</button>
        <button type="button" class="szf-chat-admin-btn" onclick="szfChatTalkToAdmin()">👨‍💼 Talk to Admin</button>
    </div>

    <div class="szf-chat-live" id="szfChatLive" style="display:none">
        <span>You are chatting with our team.</span>
        <button type="button" onclick="szfChatBackToBot()">🤖 Back to Assistant</button>
    </div>

    <form class="szf-chat-input" id="szfChatForm">
        <input type="text" id="szfChatInput" placeholder="Type here..." autocomplete="off">
        <button type="submit"><i class="bi bi-send-fill"></i></button>
    </form>
</div>

<style>
    #szfChatLauncher {
        position: fixed; bottom: 22px; right: 22px; z-index: 1500;
        width: 58px; height: 58px; border-radius: 50%;
        background: var(--primary, #E8000D); color: #fff;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.5rem; cursor: pointer; box-shadow: 0 6px 20px rgba(0,0,0,.4);
        transition: transform .2s;
    }
    #szfChatLauncher:hover { transform: scale(1.08); }
    .szf-chat-dot {
        position: absolute; top: 2px; right: 2px; width: 12px; height: 12px;
        background: #FFD700; border-radius: 50%; border: 2px solid #000;
    }
    .szf-chat-window {
        position: fixed; bottom: 92px; right: 22px; z-index: 1500;
        width: 340px; max-width: calc(100vw - 32px); height: 470px; max-height: 70vh;
        background: #111; border: 1px solid #2a2a2a; border-radius: 14px;
        display: none; flex-direction: column; overflow: hidden;
        box-shadow: 0 12px 40px rgba(0,0,0,.55);
        font-family: 'Barlow', sans-serif;
    }
    .szf-chat-window.open { display: flex; }
    .szf-chat-header {
        background: #000; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center;
        border-bottom: 2px solid var(--primary, #E8000D);
    }
    .szf-chat-title { font-family: 'Bebas Neue', sans-serif; letter-spacing: 1px; font-size: 1.05rem; color: #fff; }
    .szf-chat-status { font-size: .72rem; color: #8fd19e; }
    .szf-chat-close { background: none; border: none; color: #aaa; font-size: 1.4rem; line-height: 1; cursor: pointer; }
    .szf-chat-close:hover { color: #fff; }
    .szf-chat-body { flex: 1; overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 8px; background: #0d0d0d; }
    .szf-msg { max-width: 82%; padding: 8px 12px; border-radius: 12px; font-size: .85rem; line-height: 1.4; white-space: pre-line; }
    .szf-msg.customer { align-self: flex-end; background: var(--primary, #E8000D); color: #fff; border-bottom-right-radius: 3px; }
    .szf-msg.bot { align-self: flex-start; background: #1e1e1e; color: #eee; border-bottom-left-radius: 3px; }
    .szf-msg.admin { align-self: flex-start; background: #1a2e1a; color: #d7ffd7; border: 1px solid #2f5a2f; border-bottom-left-radius: 3px; }
    .szf-msg-time { display: block; font-size: .62rem; opacity: .6; margin-top: 3px; }
    .szf-chat-quick { display: flex; flex-wrap: wrap; gap: 6px; padding: 8px 10px; background: #0d0d0d; border-top: 1px solid #1e1e1e; }
    .szf-chat-quick button {
        background: #1a1a1a; color: #ddd; border: 1px solid #2a2a2a; border-radius: 14px;
        font-size: .72rem; padding: 5px 10px; cursor: pointer; transition: all .15s;
    }
    .szf-chat-quick button:hover { border-color: var(--primary, #E8000D); color: #fff; }
    .szf-chat-quick .szf-chat-admin-btn { background: var(--primary, #E8000D); color: #fff; border-color: var(--primary, #E8000D); font-weight: 600; }
    .szf-chat-live { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; background: #0d0d0d; border-top: 1px solid #1e1e1e; font-size: .72rem; color: #999; }
    .szf-chat-live button {
        background: #1a1a1a; color: #ddd; border: 1px solid #2a2a2a; border-radius: 14px;
        font-size: .72rem; padding: 5px 10px; cursor: pointer; transition: all .15s; white-space: nowrap;
    }
    .szf-chat-live button:hover { border-color: var(--primary, #E8000D); color: #fff; }
    .szf-chat-input { display: flex; border-top: 1px solid #1e1e1e; }
    .szf-chat-input input {
        flex: 1; background: #151515; border: none; color: #fff; padding: 12px 14px; font-size: .85rem; outline: none;
    }
    .szf-chat-input button {
        background: var(--primary, #E8000D); border: none; color: #fff; padding: 0 18px; cursor: pointer;
    }
    @media (max-width: 480px) {
        .szf-chat-window { right: 12px; bottom: 84px; width: calc(100vw - 24px); }
        #szfChatLauncher { right: 14px; bottom: 14px; }
    }
</style>

<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let lastMessageId = 0;
    let pollTimer = null;
    let opened = false;

    window.szfChatToggle = function () {
        const win = document.getElementById('szfChatWindow');
        opened = !win.classList.contains('open');
        win.classList.toggle('open');
        document.getElementById('szfChatDot').style.display = 'none';
        if (opened) {
            szfChatLoad();
            if (!pollTimer) pollTimer = setInterval(szfChatPoll, 3000);
        }
    };

    async function szfApi(url, options = {}) {
        const res = await fetch(url, {
            ...options,
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
                ...(options.headers || {}),
            },
        });
        return res.json();
    }

    function renderMessage(m) {
        const body = document.getElementById('szfChatBody');
        const div = document.createElement('div');
        div.className = 'szf-msg ' + m.sender_type;
        div.innerHTML = escapeHtml(m.message) + '<span class="szf-msg-time">' + m.time + '</span>';
        body.appendChild(div);
        lastMessageId = Math.max(lastMessageId, m.id);
    }

    function escapeHtml(str) {
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    function scrollToBottom() {
        const body = document.getElementById('szfChatBody');
        body.scrollTop = body.scrollHeight;
    }

    function setStatus(status) {
        const label = document.getElementById('szfChatStatusLabel');
        const quick = document.getElementById('szfChatQuick');
        const liveBar = document.getElementById('szfChatLive');
        if (status === 'live') {
            label.textContent = '👨‍💼 Connected to Admin';
            quick.style.display = 'none';
            liveBar.style.display = 'flex';
        } else if (status === 'resolved') {
            label.textContent = '✅ Resolved';
            quick.style.display = 'none';
            liveBar.style.display = 'none';
        } else {
            label.textContent = '🟢 Online';
            quick.style.display = 'flex';
            liveBar.style.display = 'none';
        }
    }

    async function szfChatLoad() {
        const body = document.getElementById('szfChatBody');
        if (body.dataset.loaded) return;
        body.dataset.loaded = '1';
        const data = await szfApi('{{ route("chat.open") }}');
        setStatus(data.session.status);
        if (data.messages.length === 0) {
            renderMessage({ id: 0, sender_type: 'bot', message: 'হ্যালো! আমি Shazam Fit Assistant। নিচের বাটনে ক্লিক করুন অথবা লিখুন কী জানতে চান।', time: '' });
        } else {
            data.messages.forEach(renderMessage);
        }
        scrollToBottom();
    }

    async function szfChatPoll() {
        if (!opened) return;
        const data = await szfApi('{{ route("chat.poll") }}?after_id=' + lastMessageId);
        if (data.messages.length) {
            data.messages.forEach(renderMessage);
            scrollToBottom();
        }
        setStatus(data.session.status);
    }

    window.szfChatQuickSend = function (text) {
        document.getElementById('szfChatInput').value = text;
        document.getElementById('szfChatForm').dispatchEvent(new Event('submit', { cancelable: true }));
    };

    window.szfChatTalkToAdmin = async function () {
        const data = await szfApi('{{ route("chat.talk-to-admin") }}', { method: 'POST' });
        data.messages.forEach(renderMessage);
        setStatus(data.session.status);
        scrollToBottom();
    };

    window.szfChatBackToBot = async function () {
        const data = await szfApi('{{ route("chat.back-to-bot") }}', { method: 'POST' });
        data.messages.forEach(renderMessage);
        setStatus(data.session.status);
        scrollToBottom();
    };

    document.getElementById('szfChatForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const input = document.getElementById('szfChatInput');
        const text = input.value.trim();
        if (!text) return;
        input.value = '';
        input.disabled = true;

        const data = await szfApi('{{ route("chat.send") }}', {
            method: 'POST',
            body: new URLSearchParams({ message: text }),
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        });
        data.messages.forEach(renderMessage);
        setStatus(data.session.status);
        scrollToBottom();
        input.disabled = false;
        input.focus();
    });
})();
</script>
