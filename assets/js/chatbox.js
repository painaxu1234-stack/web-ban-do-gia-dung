(() => {
    'use strict';
    const root = document.getElementById('shopChat');
    if (!root) return;

    const panel = document.getElementById('chatPanel');
    const launcher = document.getElementById('chatOpen');
    const close = document.getElementById('chatClose');
    const handoff = document.getElementById('chatHandoff');
    const status = document.getElementById('chatStatus');
    const notice = document.getElementById('chatNotice');
    const retry = document.getElementById('chatRetry');
    const list = document.getElementById('chatMessages');
    const input = document.getElementById('chatInput');
    const send = document.getElementById('chatSend');
    const form = document.getElementById('chatForm');
    const shortcuts = Array.from(root.querySelectorAll('.sc-quick button'));
    const labels = {
        bot: 'Trợ lý AI đang hỗ trợ',
        waiting: 'Đang chờ nhân viên',
        staff: 'Nhân viên Gia Dụng Shop đang hỗ trợ'
    };
    let state = 'bot';
    let thread = 0;
    let after = 0;
    let version = 0;
    let opener = launcher;
    let busy = false;
    let polling = false;
    let interval;
    let failedRequest;
    let welcomeRow;
    const markRead=()=>{if(!panel.hidden)globalThis.ShopNotifications?.read('support',thread,after,list);};

    function messageKey() {
        return Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
    }

    function productLink(product) {
        const link = document.createElement('a');
        link.className = 'sc-product-link';
        link.href = root.dataset.products + Number(product.id);
        const title = document.createElement('strong');
        title.textContent = product.name;
        const price = document.createElement('small');
        price.textContent = Number(product.price).toLocaleString('vi-VN') + 'đ';
        const content = document.createElement('span');
        content.append(title, price);
        link.append(content, '↗');
        return link;
    }

    function render(message) {
        const row = document.createElement('div');
        row.className = 'sc-message-row';
        const bubble = document.createElement('div');
        bubble.className = 'sc-message';
        const name = document.createElement('div');
        name.className = 'sc-sender';
        if (message.role === 'customer') {
            row.classList.add('user');
            name.textContent = root.dataset.name || 'Bạn';
        } else if (message.role === 'system') {
            row.classList.add('sc-system');
            name.textContent = 'Thông báo';
        } else {
            const staff = message.role === 'staff';
            const icon = document.createElement('span');
            icon.className = staff ? 'sc-bot-icon bi bi-person-badge' : 'sc-bot-icon bi bi-stars';
            icon.setAttribute('aria-hidden', 'true');
            row.append(icon);
            name.textContent = staff ? 'Nhân viên Gia Dụng Shop' : 'Trợ lý AI';
        }
        bubble.append(name, document.createTextNode(message.text));
        for (const product of message.products || []) {
            const id = Number(product?.id);
            if (Number.isInteger(id) && id > 0 && Number.isFinite(Number(product.price))) bubble.append(productLink(product));
        }
        if (message.at) {
            const time = document.createElement('small');
            time.className = 'sc-message-time';
            time.textContent = new Date(message.at).toLocaleTimeString('vi-VN', {hour:'2-digit', minute:'2-digit'});
            bubble.append(time);
        }
        row.append(bubble);
        if(message.role==='customer'&&message.avatar){const photo=document.createElement('img');photo.className='sc-user-avatar';photo.src=message.avatar;photo.alt='';photo.addEventListener('error',()=>photo.remove(),{once:true});row.append(photo);}
        list.append(row);
        return row;
    }

    function updateControls() {
        root.dataset.state = state;
        if (status.textContent !== labels[state]) status.textContent = labels[state];
        handoff.disabled = busy || state !== 'bot';
        send.disabled = busy;
        retry.disabled = busy;
        shortcuts.forEach(button => { button.disabled = busy || state !== 'bot'; });
        form.setAttribute('aria-busy', String(busy));
    }

    function apply(snapshot, forceScroll = false) {
        const nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 75;
        if (snapshot.id !== thread || snapshot.version !== version) {
            thread = snapshot.id;
            version = snapshot.version;
            after = 0;
            list.replaceChildren();
            welcomeRow = null;
        }
        if (snapshot.messages.length && welcomeRow) {
            welcomeRow.remove();
            welcomeRow = null;
        }
        for (const message of snapshot.messages) {
            if (message.id <= after) continue;
            after = message.id;
            render(message);
        }
        if (!after && !welcomeRow) welcomeRow = render({role:'bot', text:'Chào bạn! Mình có thể tư vấn sản phẩm hoặc giúp bạn kiểm tra đơn hàng. Bạn cũng có thể chọn Gặp nhân viên để chat trực tiếp với shop.'});
        state = snapshot.state;
        updateControls();
        if (nearBottom || forceScroll) list.scrollTop = list.scrollHeight;
        markRead();
    }

    async function post(payload) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 35000);
        try {
            const response = await fetch(root.dataset.endpoint, {
                method: 'POST',
                headers: {'Content-Type':'application/json'},
                body: JSON.stringify({...payload, thread, after, version, csrf:root.dataset.csrf}),
                signal: controller.signal
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.success) throw new Error(result?.message || 'Chưa kết nối được với chat.');
            return result.thread;
        } finally {
            clearTimeout(timer);
        }
    }

    async function sync() {
        if (busy || polling || panel.hidden) return;
        polling = true;
        try {
            let snapshot;
            do {
                snapshot = await post({action:'sync'});
                if (busy || panel.hidden) break;
                apply(snapshot);
                if (!failedRequest) notice.textContent = '';
            } while (snapshot.more);
        } catch {
            if (!failedRequest && !busy) notice.textContent = 'Đang kết nối lại với cuộc trò chuyện…';
        } finally {
            polling = false;
        }
    }

    async function submit(payload) {
        if (busy) return;
        busy = true;
        updateControls();
        retry.hidden = true;
        notice.textContent = state === 'bot' && payload.action === 'send' ? 'Trợ lý đang xử lý tin nhắn…' : 'Đang gửi…';
        try {
            const snapshot = await post(payload);
            apply(snapshot, true);
            notice.textContent = '';
            failedRequest = null;
        } catch (error) {
            failedRequest = payload;
            retry.hidden = false;
            notice.textContent = error.name === 'AbortError' || error instanceof TypeError
                ? 'Kết nối bị gián đoạn. Bạn có thể thử gửi lại.'
                : error.message;
        } finally {
            busy = false;
            updateControls();
            sync();
        }
    }

    function ask(value) {
        const text = value.trim();
        if (!text || busy) return;
        input.value = '';
        submit({action:'send', message:text, key:messageKey()});
        input.focus({preventScroll:true});
    }

    function show(trigger) {
        if (!panel.hidden) return;
        const menu = trigger.closest?.('details');
        opener = menu ? menu.querySelector('summary') : trigger;
        if (menu) menu.open = false;
        panel.hidden = false;
        launcher.setAttribute('aria-expanded', 'true');
        notice.textContent = 'Đang tải cuộc trò chuyện…';
        sync();
        interval = setInterval(sync, 2500);
        input.focus({preventScroll:true});
    }

    function hide() {
        panel.hidden = true;
        launcher.setAttribute('aria-expanded', 'false');
        clearInterval(interval);
        opener.focus({preventScroll:true});
    }

    launcher.addEventListener('click', () => panel.hidden ? show(launcher) : hide());
    close.addEventListener('click', hide);
    panel.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
    document.querySelectorAll('[data-chat-open]').forEach(button => {
        button.setAttribute('aria-controls', 'chatPanel');
        button.addEventListener('click', () => show(button));
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        ask(input.value);
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            if (!busy) form.requestSubmit();
        }
    });
    shortcuts.forEach(button => button.addEventListener('click', () => ask(button.dataset.question)));
    handoff.addEventListener('click', () => submit({action:'handoff', key:messageKey()}));
    retry.addEventListener('click', () => { if (failedRequest) submit(failedRequest); });
    list.addEventListener('scroll',markRead,{passive:true});
    if(typeof window!=='undefined')window.addEventListener('focus',markRead);
    document.addEventListener?.('visibilitychange',markRead);
    updateControls();
    if(typeof location!=='undefined'&&new URLSearchParams(location.search).get('chat')==='1')show(launcher);
})();
