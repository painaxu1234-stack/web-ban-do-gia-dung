(() => {
    'use strict';
    const make = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    function avatar(name, className = '', url = '') {
        const label = name.replace(/\s*\(@[^)]*\)|\s*·\s*#\d+/g, '').replace(/^@/, '').trim();
        const words = label.split(/[\s_]+/).filter(Boolean);
        const initials = words.length > 1 ? words[0][0] + words[words.length - 1][0] : label.slice(0, 2);
        const node = make('span', 'chat-avatar ' + className, initials.toLocaleUpperCase('vi-VN') || '?');
        node.dataset.tone = String([...label].reduce((sum, letter) => sum + letter.codePointAt(0), 0) % 4);
        node.setAttribute('aria-hidden', 'true');
        if(url){const img=make('img','');img.src=url;img.alt='';img.addEventListener('error',()=>img.remove(),{once:true});node.append(img);}
        return node;
    }
    const dayKey = date => date.getFullYear() + '-' + date.getMonth() + '-' + date.getDate();
    function dayLabel(date) {
        const today = new Date();
        const yesterday = new Date();
        yesterday.setDate(today.getDate() - 1);
        if (dayKey(date) === dayKey(today)) return 'Hôm nay';
        if (dayKey(date) === dayKey(yesterday)) return 'Hôm qua';
        return date.toLocaleDateString('vi-VN', {day:'2-digit',month:'2-digit',year:'numeric'});
    }
    function shortTime(at) {
        const date = new Date(at);
        return dayKey(date) === dayKey(new Date())
            ? date.toLocaleTimeString('vi-VN', {hour:'2-digit',minute:'2-digit'})
            : date.toLocaleDateString('vi-VN', {day:'2-digit',month:'2-digit'});
    }
    function queueItem(thread, selected, onClick, stateLabel = '') {
        const button = make('button', 'chat-queue-item');
        button.type = 'button';
        button.dataset.thread = button.dataset.id = String(thread.id);
        if (thread.state) button.dataset.state = thread.state;
        button.setAttribute('aria-pressed', String(thread.id === selected));
        const copy = make('span', 'chat-queue-copy');
        const line = make('span', 'chat-queue-top');
        line.append(make('strong', '', thread.name));
        if (thread.at) line.append(make('time', '', shortTime(thread.at)));
        if (thread.unread>0) {
            const unread=make('span','chat-unread-count',thread.unread>99?'99+':String(thread.unread));
            unread.setAttribute('aria-label',thread.unread+' tin chưa đọc');
            line.append(unread);button.dataset.unread='true';
        }
        copy.append(line);
        if (thread.title) copy.append(make('span', 'chat-queue-subject', thread.title));
        copy.append(make('span', 'chat-queue-preview', thread.preview || 'Bắt đầu cuộc trò chuyện'));
        if (stateLabel) copy.append(make('span', 'chat-state-badge', stateLabel));
        button.append(avatar(thread.name,'',thread.avatar), copy);
        button.addEventListener('click', onClick);
        return button;
    }
    function reset(log) {
        log.replaceChildren();
        delete log.dataset.day;
        delete log.dataset.sender;
    }
    function empty(log, title, description) {
        if (log.querySelector('[data-chat-empty]')) return;
        const box = make('div', 'chat-empty');
        box.dataset.chatEmpty = 'true';
        const symbol = make('span', 'chat-empty-symbol');
        const icon = document.createElementNS('http://www.w3.org/2000/svg','svg');
        icon.setAttribute('viewBox','0 0 24 24');
        const path = document.createElementNS('http://www.w3.org/2000/svg','path');
        path.setAttribute('d','M5 4h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-6 4V6a2 2 0 0 1 2-2Zm3 5h8M8 13h5');
        icon.append(path);
        symbol.append(icon);
        symbol.setAttribute('aria-hidden', 'true');
        box.append(symbol, make('h3', '', title), make('p', '', description));
        log.append(box);
    }
    function append(log, message, productBase = '') {
        log.querySelector('[data-chat-empty]')?.remove();
        const date = new Date(message.at);
        const key = dayKey(date);
        if (Number.isFinite(date.getTime()) && log.dataset.day !== key) {
            log.append(make('div', 'chat-day', dayLabel(date)));
            log.dataset.day = key;
            delete log.dataset.sender;
        }
        const system = message.role === 'system';
        const senderKey = message.role || message.name;
        const grouped = !system && log.dataset.sender === senderKey;
        const bubble = make('article', 'chat-inbox-bubble' + (message.mine ? ' staff' : '') + (system ? ' system' : '') + (grouped ? ' grouped' : ''));
        if (!system && !grouped) {
            const sender=make('strong','chat-message-sender',message.mine?'Bạn':message.name);
            if(message.avatar){const photo=make('img','chat-message-avatar');photo.src=message.avatar;photo.alt='';photo.addEventListener('error',()=>photo.remove(),{once:true});sender.prepend(photo);}
            bubble.append(sender);
        }
        bubble.append(make('div', 'chat-message-body', message.text));
        for (const product of message.products || []) {
            const id = Number(product?.id);
            if (!Number.isInteger(id) || id < 1 || !productBase) continue;
            const link = make('a', 'chat-product-link', product.name + ' · ' + Number(product.price).toLocaleString('vi-VN') + 'đ ↗');
            link.href = productBase + id;
            bubble.append(link);
        }
        if (Number.isFinite(date.getTime())) {
            const meta = make('small', 'chat-message-meta');
            const time = make('time', '', date.toLocaleTimeString('vi-VN', {hour:'2-digit',minute:'2-digit'}));
            time.dateTime = date.toISOString();
            time.title = date.toLocaleString('vi-VN');
            meta.append(time);
            if (message.mine) {
                const sent = make('span', 'chat-sent-check', '✓');
                sent.setAttribute('aria-label', 'Đã gửi');
                meta.append(sent);
            }
            bubble.append(meta);
        }
        log.append(bubble);
        log.dataset.sender = system ? '' : senderKey;
    }
    function select(app, queue, id) {
        queue.querySelectorAll('.chat-queue-item').forEach(button => button.setAttribute('aria-pressed', String(Number(button.dataset.thread) === id)));
        app.dataset.view = 'thread';
        if (matchMedia('(max-width: 760px)').matches) app.querySelector('.chat-inbox').scrollIntoView({block:'start'});
    }
    function setAvatar(target, name, url='') {
        const key=name+'|'+(url||'');if(target.dataset.avatarKey===key&&target.hasChildNodes())return;
        target.dataset.avatarKey=key;target.replaceChildren(avatar(name,'',url));
    }
    function loading(queue) {
        queue.replaceChildren(make('p','chat-queue-empty','Đang tải hội thoại…'));
        queue.setAttribute('aria-busy','true');
    }
    function back(app) {
        app.dataset.view = 'list';
        if (matchMedia('(max-width:760px)').matches) app.querySelector('.chat-inbox').scrollIntoView({block:'start'});
    }
    function composer(form, input) {
        input.addEventListener('input', () => {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 120) + 'px';
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && !matchMedia('(pointer: coarse)').matches) {
                event.preventDefault();
                if (form.getAttribute('aria-busy') !== 'true') form.requestSubmit();
            }
        });
        return () => { input.style.height = ''; };
    }
    function sending(form, value) {
        form.setAttribute('aria-busy', String(value));
        const label = form.querySelector('.chat-send-label');
        if (label) label.textContent = value ? 'Đang gửi' : 'Gửi';
    }
    function menu(details) {
        document.addEventListener('click',event=>{if(!details.contains(event.target))details.open=false;});
        details.addEventListener('keydown',event=>{
            if(event.key==='Escape') { details.open=false;details.querySelector('summary').focus(); }
        });
    }
    window.ShopChatUI = {avatar,queueItem,reset,empty,append,select,setAvatar,composer,sending,menu,back,loading};
})();
