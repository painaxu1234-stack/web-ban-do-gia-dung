(() => {
    'use strict';
    const app = document.getElementById('adminChat');
    if (!app) return;

    const queue = document.getElementById('inboxQueue');
    const title = document.getElementById('inboxTitle');
    const status = document.getElementById('inboxState');
    const notice = document.getElementById('inboxNotice');
    const list = document.getElementById('inboxMessages');
    const form = document.getElementById('inboxReply');
    const input = document.getElementById('inboxInput');
    const send = document.getElementById('inboxSend');
    const resume = document.getElementById('inboxResume');
    const prev = document.getElementById('inboxPrev');
    const next = document.getElementById('inboxNext');
    const filter = document.getElementById('inboxFilter');
    const remove = document.getElementById('inboxDelete');
    const restore = document.getElementById('inboxRestore');
    const ui = window.ShopChatUI;
    const avatar = document.getElementById('inboxAvatar');
    const actions = document.getElementById('inboxActions');
    const archived = document.getElementById('inboxArchived');
    const resetInput = ui.composer(form,input);
    ui.menu(actions);
    const labels = {bot:'AI đang hỗ trợ', waiting:'Chờ nhân viên', staff:'Nhân viên đang hỗ trợ'};
    const senders = {customer:'Khách hàng', bot:'Trợ lý AI', staff:'Nhân viên Gia Dụng Shop', system:'Thông báo'};
    let page = 1;
    let selected = 0;
    let after = 0;
    let version = 0;
    let state = 'bot';
    let threads = [];
    let busy = false;
    let queueBusy = false;
    let threadBusy = false;
    let requestedThread = Number(app.dataset.thread);
    let failedReply;
    const markRead=()=>{if(!form.hidden)globalThis.ShopNotifications?.read('staff',selected,after,list);};
    function clearThread() {
        selected = after = version = 0;
        app.dataset.activeThread='';
        ui.reset(list);
        ui.empty(list,'Lắng nghe và hỗ trợ khách hàng','Chọn một cuộc trò chuyện để xem lịch sử và gửi phản hồi từ shop.');
        title.textContent = 'Những cuộc trò chuyện của shop';
        status.textContent = '';
        avatar.replaceChildren();
        form.hidden = resume.hidden = remove.hidden = restore.hidden = actions.hidden = archived.hidden = true;
        actions.open = false;
        app.dataset.view = 'list';
    }

    async function request(payload) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch(app.dataset.endpoint, {
                method:'POST', headers:{'Content-Type':'application/json'},
                body:JSON.stringify({...payload, csrf:app.dataset.csrf}), signal:controller.signal
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.success) {
                const error = new Error(result?.message || 'Hộp thư chưa kết nối được.');
                error.status = response.status;
                throw error;
            }
            return result;
        } finally {
            clearTimeout(timer);
        }
    }

    function renderQueue() {
        const focused = document.activeElement?.dataset?.id;
        const items = threads.map(thread => ui.queueItem(thread,selected,()=>open(thread),labels[thread.state]));
        queue.replaceChildren(...items);
        if (!items.length) {
            const empty = document.createElement('p');
            empty.className = 'chat-queue-empty';
            empty.textContent = filter.value === 'deleted' ? 'Thùng rác đang trống.' : 'Chưa có cuộc trò chuyện ở trang này.';
            queue.append(empty);
        }
        if (focused) items.find(button => button.dataset.id === focused)?.focus({preventScroll:true});
    }

    function apply(snapshot) {
        if (snapshot.id !== selected) return;
        app.dataset.activeThread=String(selected);
        title.textContent = snapshot.name || title.textContent;
        ui.setAvatar(avatar,title.textContent,snapshot.avatar);
        senders.customer = title.textContent;
        if (snapshot.version !== version) {
            version = snapshot.version;
            after = 0;
            ui.reset(list);
        }
        const nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
        for (const entry of snapshot.messages) {
            if (entry.id <= after) continue;
            after = entry.id;
            ui.append(list,{...entry,name:senders[entry.role],mine:entry.role==='staff'},app.dataset.products);
        }
        if (nearBottom) list.scrollTop = list.scrollHeight;
        state = snapshot.state;
        status.textContent = labels[state];
        resume.hidden = state === 'bot' || filter.value === 'deleted';
        if (!after) ui.empty(list,'Chưa có tin nhắn','Phản hồi của shop sẽ được gửi trong cuộc trò chuyện này.');
        markRead();
    }

    async function refreshQueue() {
        if (queueBusy) return;
        queueBusy = true;
        const currentFilter = filter.value;
        const currentPage = page;
        try {
            const result = await request({action:'queue',page:currentPage,deleted:currentFilter==='deleted'});
            if (currentFilter !== filter.value || currentPage !== page) return;
            if (JSON.stringify(threads) !== JSON.stringify(result.threads) || !queue.hasChildNodes() || queue.getAttribute('aria-busy')==='true') {
                threads = result.threads;
                renderQueue();
            }
            prev.disabled = page <= 1;
            next.disabled = !result.more;
            if (!selected && requestedThread > 0) {
                const id=requestedThread;
                requestedThread=0;
                open(threads.find(thread=>thread.id===id)||{id,name:'Đang tải cuộc trò chuyện',state:'bot'});
            } else if (!selected && threads.length && !matchMedia('(max-width:760px)').matches) open(threads[0]);
        } catch (error) {
            if (queue.getAttribute('aria-busy')==='true') queue.replaceChildren();
            if (!selected) notice.textContent = error.message;
        } finally {
            queueBusy = false;
            queue.setAttribute('aria-busy','false');
            if (currentFilter !== filter.value || currentPage !== page) refreshQueue();
        }
    }

    async function refreshThread() {
        if (!selected || busy || threadBusy) return;
        threadBusy = true;
        const id = selected;
        try {
            let result;
            do {
                result = await request({action:'thread',id,after,version});
                if (id !== selected || busy) break;
                apply(result.thread);
                if (!failedReply) notice.textContent = '';
            } while (result.thread.more);
        } catch (error) {
            if (id === selected) {
                notice.textContent = error.message;
                if (error.status === 404) {
                    clearThread();
                    refreshQueue();
                }
            }
        } finally {
            threadBusy = false;
            if (id !== selected) refreshThread();
        }
    }

    function open(thread) {
        if (busy) return;
        ui.select(app,queue,thread.id);
        if (selected === thread.id) return;
        selected = thread.id;
        after = 0;
        version = 0;
        title.textContent = thread.name;
        ui.setAvatar(avatar,thread.name,thread.avatar);
        actions.hidden = false;
        actions.open = false;
        archived.hidden = filter.value !== 'deleted';
        status.textContent = labels[thread.state];
        resume.hidden = thread.state === 'bot' || filter.value==='deleted';
        remove.hidden = filter.value==='deleted';
        restore.hidden = filter.value!=='deleted';
        ui.reset(list);
        input.value = '';
        resetInput();
        failedReply = null;
        notice.textContent = '';
        form.hidden = filter.value==='deleted';
        renderQueue();
        refreshThread();
    }

    async function act(action, message = '') {
        if (!selected || busy) return;
        busy = true;
        ui.sending(form,true);
        send.disabled = resume.disabled = remove.disabled = restore.disabled = filter.disabled = true;
        const key = failedReply?.message === message && action === 'reply'
            ? failedReply.key
            : Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2,'0')).join('');
        try {
            const result = await request({action,id:selected,after,version,message,key});
            if (action === 'delete' || action === 'restore') {
                clearThread();
                return;
            }
            apply(result.thread);
            if (action === 'reply' && input.value.trim() === message) { input.value = ''; resetInput(); }
            failedReply = null;
            notice.textContent = '';
        } catch (error) {
            if (action === 'reply') failedReply = {message,key};
            notice.textContent = error.message;
        } finally {
            busy = false;
            ui.sending(form,false);
            actions.open = false;
            send.disabled = resume.disabled = remove.disabled = restore.disabled = filter.disabled = false;
            refreshQueue();
            refreshThread();
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        const message = input.value.trim();
        if (message) act('reply', message);
    });
    resume.addEventListener('click', () => act('resume'));
    remove.addEventListener('click', () => act('delete'));
    restore.addEventListener('click', () => act('restore'));
    filter.addEventListener('change', () => {
        clearThread();
        page = 1;
        threads = [];
        ui.loading(queue);
        refreshQueue();
    });
    prev.addEventListener('click', () => { if (!queueBusy && page > 1) { page--; ui.loading(queue);refreshQueue(); } });
    next.addEventListener('click', () => { if (!queueBusy) { page++; ui.loading(queue);refreshQueue(); } });
    document.getElementById('inboxBack').addEventListener('click',()=>{ui.back(app);actions.open=false;});
    list.addEventListener('scroll',markRead,{passive:true});
    window.addEventListener('focus',markRead);
    document.addEventListener('visibilitychange',markRead);
    document.addEventListener('shop:messages-read',event=>{if(event.detail.kind==='staff')refreshQueue();});
    function refresh() {
        if (!document.hidden) {
            refreshQueue();
            refreshThread();
        }
    }
    clearThread();
    ui.loading(queue);
    refresh();
    setInterval(refresh, 2500);
})();
