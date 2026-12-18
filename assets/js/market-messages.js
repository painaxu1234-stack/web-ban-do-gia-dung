(() => {
    'use strict';
    const app = document.getElementById('marketMessages');
    if (!app) return;
    const queue = document.getElementById('marketMessageQueue');
    const title = document.getElementById('marketMessageTitle');
    const product = document.getElementById('marketMessageProduct');
    const log = document.getElementById('marketMessageLog');
    const notice = document.getElementById('marketMessageNotice');
    const filter = document.getElementById('marketMessageFilter');
    const form = document.getElementById('marketMessageForm');
    const input = document.getElementById('marketMessageInput');
    const send = document.getElementById('marketMessageSend');
    const remove = document.getElementById('marketMessageDelete');
    const restore = document.getElementById('marketMessageRestore');
    const prev = document.getElementById('marketMessagePrev');
    const next = document.getElementById('marketMessageNext');
    const ui = window.ShopChatUI;
    const avatar = document.getElementById('marketMessageAvatar');
    const context = document.getElementById('marketMessageContext');
    const productLink = document.getElementById('marketMessageProductLink');
    const actions = document.getElementById('marketMessageActions');
    const archived = document.getElementById('marketMessageArchived');
    const resetInput = ui.composer(form,input);
    ui.menu(actions);
    let selected = 0;
    let after = 0;
    let page = 1;
    let busy = false;
    let refreshing = false;
    let pending;
    let queueSignature = '';
    const markRead=()=>{if(!form.hidden)globalThis.ShopNotifications?.read('market',selected,after,log);};

    async function request(payload) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch(app.dataset.endpoint, {
                method:'POST', headers:{'Content-Type':'application/json'},
                body:JSON.stringify({...payload,csrf:app.dataset.csrf}), signal:controller.signal
            });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Chưa tải được tin nhắn.');
            return data;
        } finally {
            clearTimeout(timer);
        }
    }

    function clear() {
        selected = after = 0;
        app.dataset.activeThread='';
        title.textContent = 'Chọn cuộc trò chuyện';
        product.textContent = '';
        ui.reset(log);
        ui.empty(log,'Một tin nhắn, bắt đầu kết nối','Chọn một hội thoại để trao đổi về sản phẩm, lịch nhận hàng và những điều bạn quan tâm.');
        avatar.replaceChildren();
        context.hidden = actions.hidden = archived.hidden = true;
        app.dataset.view = 'list';
        form.hidden = remove.hidden = restore.hidden = true;
        pending = null;
        actions.open = false;
        notice.textContent = '';
    }

    function apply(thread) {
        if (thread.id !== selected) return;
        app.dataset.activeThread=String(selected);
        title.textContent = thread.name;
        product.textContent = thread.title;
        ui.setAvatar(avatar,thread.name,thread.avatar);
        context.hidden = actions.hidden = false;
        productLink.href = app.dataset.products + thread.product_id;
        form.hidden = filter.value === 'deleted';
        remove.hidden = filter.value === 'deleted';
        restore.hidden = filter.value !== 'deleted';
        archived.hidden = filter.value !== 'deleted';
        const firstPage = after === 0;
        const nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 80;
        for (const message of thread.messages) {
            if (message.id <= after) continue;
            after = message.id;
            ui.append(log,message);
        }
        if (!after) ui.empty(log,'Bắt đầu cuộc trò chuyện','Gửi lời chào và trao đổi trực tiếp về món đồ này.');
        if (nearBottom || firstPage) log.scrollTop = log.scrollHeight;
        markRead();
    }

    async function read() {
        const id = selected;
        if (!id) return;
        let data;
        do {
            data = await request({action:'read',id,after});
            if (id !== selected) return;
            apply(data.thread);
        } while (data.thread.more);
    }

    async function open(id) {
        if (busy) return;
        ui.select(app,queue,id);
        if (selected === id) return;
        selected = id;
        after = 0;
        pending = null;
        input.value = '';
        notice.textContent = '';
        ui.reset(log);
        resetInput();
        actions.open = false;
        try { await read(); }
        catch (error) { notice.textContent = error.message; }
    }

    async function refresh() {
        if (busy || refreshing || document.hidden) return;
        refreshing = true;
        const currentFilter = filter.value;
        const currentPage = page;
        try {
            const data = await request({action:'queue',page:currentPage,deleted:currentFilter==='deleted'});
            if (currentFilter !== filter.value || currentPage !== page) return;
            const focused = document.activeElement?.dataset?.thread;
            const signature = JSON.stringify([data.threads,selected,currentFilter,currentPage]);
            if (signature !== queueSignature || !queue.hasChildNodes()) {
                queueSignature = signature;
                const buttons = data.threads.map(thread => ui.queueItem(thread,selected,()=>open(thread.id)));
                queue.replaceChildren(...buttons);
                if (!buttons.length) {
                    const empty = document.createElement('p');
                    empty.className = 'chat-queue-empty';
                    empty.textContent = currentFilter === 'deleted' ? 'Thùng rác đang trống.' : 'Chưa có hội thoại. Chọn Nhắn người bán tại sản phẩm để bắt đầu.';
                    queue.append(empty);
                }
                if (focused) buttons.find(button=>button.dataset.thread===focused)?.focus({preventScroll:true});
            }
            prev.disabled = page <= 1;
            next.disabled = !data.more;
            if (selected) await read();
        } catch (error) {
            if (queue.getAttribute('aria-busy')==='true') queue.replaceChildren();
            notice.textContent = error.message;
        } finally {
            refreshing = false;
            queue.setAttribute('aria-busy','false');
            if (currentFilter !== filter.value || currentPage !== page) refresh();
        }
    }

    async function act(action) {
        if (!selected || busy) return;
        const message = input.value.trim();
        if (action === 'send' && !message) return;
        const key = pending?.message === message ? pending.key
            : Array.from(crypto.getRandomValues(new Uint8Array(16)),byte=>byte.toString(16).padStart(2,'0')).join('');
        busy = true;
        ui.sending(form,true);
        send.disabled = remove.disabled = restore.disabled = filter.disabled = true;
        try {
            const data = await request({action,id:selected,after,message,key});
            if (action === 'send') {
                apply(data.thread);
                if (input.value.trim() === message) { input.value = ''; resetInput(); }
                pending = null;
                log.scrollTop = log.scrollHeight;
            } else {
                clear();
            }
            notice.textContent = action === 'delete' ? 'Đã chuyển vào thùng rác. Bạn có thể khôi phục.' : '';
        } catch (error) {
            if (action === 'send') pending = {message,key};
            notice.textContent = error.message;
        } finally {
            busy = false;
            ui.sending(form,false);
            actions.open = false;
            send.disabled = remove.disabled = restore.disabled = filter.disabled = false;
            refresh();
        }
    }

    form.addEventListener('submit',event=>{event.preventDefault();act('send');});
    remove.addEventListener('click',()=>act('delete'));
    restore.addEventListener('click',()=>act('restore'));
    filter.addEventListener('change',()=>{if(busy)return;clear();page=1;queueSignature='';ui.loading(queue);refresh();});
    prev.addEventListener('click',()=>{if(page>1&&!refreshing){page--;ui.loading(queue);refresh();}});
    next.addEventListener('click',()=>{if(!refreshing){page++;ui.loading(queue);refresh();}});
    document.getElementById('marketMessageBack').addEventListener('click',()=>{ui.back(app);actions.open=false;});
    log.addEventListener('scroll',markRead,{passive:true});
    window.addEventListener('focus',markRead);
    document.addEventListener('visibilitychange',markRead);
    document.addEventListener('shop:messages-read',event=>{if(event.detail.kind==='market')refresh();});
    async function initialize() {
        try {
            if (Number(app.dataset.listing)>0) {
                const data=await request({action:'start',listing:Number(app.dataset.listing),order:Number(app.dataset.order)});
                selected=data.thread.id;
                apply(data.thread);
                ui.select(app,queue,selected);
            } else if (Number(app.dataset.thread)>0) {
                await open(Number(app.dataset.thread));
            }
            await refresh();
        } catch (error) { notice.textContent=error.message; }
    }
    clear();
    ui.loading(queue);
    initialize();
    setInterval(refresh,2500);
})();
