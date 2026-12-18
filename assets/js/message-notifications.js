(() => {
    'use strict';
    const root=document.getElementById('messageNotifications');
    if(!root) return;
    const trigger=document.getElementById('mnTrigger'),badge=document.getElementById('mnBadge');
    const panel=document.getElementById('mnPanel'),list=document.getElementById('mnList');
    const summary=document.getElementById('mnSummary'),status=document.getElementById('mnStatus');
    const desktop=document.getElementById('mnDesktop');
    const title=document.title,storageKey='shop-message-alerts:'+root.dataset.user;
    const toastBox=document.createElement('div');
    toastBox.className='mn-toasts';toastBox.setAttribute('aria-live','polite');toastBox.setAttribute('aria-label','Tin nhắn vừa nhận');
    document.body.append(toastBox);
    let timer,busy=false,again=false,loaded=false,memory={};
    const readCursors=new Map(),pendingReads=new Map();
    const make=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node;};
    const keyOf=item=>item.kind+':'+item.thread_id;
    const safeUrl=value=>{const url=new URL(value,location.href);if(url.origin!==location.origin)throw new Error('Invalid message URL');return url.href;};
    async function request(payload) {
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),10000);
        try {
            const response=await fetch(root.dataset.endpoint,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf:root.dataset.csrf}),signal:controller.signal});
            const data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||'Chưa tải được thông báo.');return data;
        } finally { clearTimeout(timeout); }
    }
    function visibleAtBottom(log) {
        if(document.hidden||!document.hasFocus()||!log||!log.getClientRects().length)return false;
        const rect=log.getBoundingClientRect();
        return rect.bottom>0&&rect.top<innerHeight&&log.scrollHeight-log.scrollTop-log.clientHeight<35;
    }
    function isReading(item) {
        const app=document.getElementById(item.kind==='market'?'marketMessages':'adminChat');
        if(item.kind==='support')return !document.getElementById('chatPanel')?.hidden&&visibleAtBottom(document.getElementById('chatMessages'));
        if(!app||Number(app.dataset.activeThread)!==item.thread_id)return false;
        const form=document.getElementById(item.kind==='market'?'marketMessageForm':'inboxReply');
        return !form.hidden&&visibleAtBottom(document.getElementById(item.kind==='market'?'marketMessageLog':'inboxMessages'));
    }
    function position() {
        const rect=trigger.getBoundingClientRect(),width=Math.min(370,innerWidth-24);
        panel.style.left=Math.max(12,Math.min(rect.right-width,innerWidth-width-12))+'px';
        const top=Math.max(12,Math.min(rect.bottom+10,innerHeight-230));
        panel.style.top=top+'px';panel.style.maxHeight=Math.max(180,innerHeight-top-12)+'px';
    }
    function close() { panel.hidden=true;trigger.setAttribute('aria-expanded','false'); }
    trigger.addEventListener('click',()=>{panel.hidden=!panel.hidden;trigger.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden){position();refresh();}});
    document.getElementById('mnClose').addEventListener('click',()=>{close();trigger.focus();});
    document.getElementById('mnRefresh').addEventListener('click',refresh);
    document.addEventListener('click',event=>{if(!root.contains(event.target))close();});
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!panel.hidden){close();trigger.focus();}});
    window.addEventListener('resize',()=>{if(!panel.hidden)position();});
    window.addEventListener('scroll',()=>{if(!panel.hidden)position();},{passive:true});
    function render(data) {
        loaded=true;const total=Number(data.total)||0;
        badge.hidden=total===0;badge.textContent=total>99?'99+':String(total);
        trigger.setAttribute('aria-label','Thông báo tin nhắn'+(total?', '+total+' chưa đọc':''));
        document.title=total?'('+total+') '+title:title;
        summary.textContent=total?total+' tin nhắn chưa đọc':'Bạn đã đọc hết tin nhắn';
        const focused=document.activeElement?.dataset?.notification;
        const entries=data.items.map(item=>{
            const link=make('a','mn-item');link.href=safeUrl(item.url);link.dataset.notification=keyOf(item);
            const avatar=make('span','mn-avatar',item.name.replace(/^@/,'').slice(0,2).toLocaleUpperCase('vi-VN'));avatar.setAttribute('aria-hidden','true');
            if(item.avatar){const photo=make('img','');photo.src=safeUrl(item.avatar);photo.alt='';photo.addEventListener('error',()=>photo.remove(),{once:true});avatar.append(photo);}
            const copy=make('span','mn-item-copy'),top=make('span','mn-item-top');
            top.append(make('strong','',item.name),make('span','mn-unread',item.count>99?'99+':String(item.count)));
            const date=new Date(item.at),time=make('time','',date.toLocaleString('vi-VN',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}));
            copy.append(top,make('small','',item.context),make('span','mn-item-preview',item.preview),time);link.append(avatar,copy);return link;
        });
        list.replaceChildren(...entries);
        if(!entries.length){const empty=make('p','mn-empty');empty.append(make('strong','','Hộp thư đã được cập nhật'),'Tin nhắn mới sẽ xuất hiện tại đây.');list.append(empty);}
        if(focused)entries.find(node=>node.dataset.notification===focused)?.focus({preventScroll:true});
        status.textContent='';
        for(const toast of Array.from(toastBox.children))if(!data.items.some(item=>keyOf(item)===toast.dataset.key))toast.remove();
    }
    function stored() { try {return JSON.parse(localStorage.getItem(storageKey))||{};}catch{return memory;} }
    async function notify(items) {
        const claim=()=>{
            const seen=stored(),fresh=[];let changed=false;
            const background=document.hidden||!document.hasFocus();
            const canAlert=!background||('Notification' in window&&Notification.permission==='granted');
            for(const item of items){const key=keyOf(item),reading=isReading(item);if(item.message_id>(Number(seen[key])||0)&&(reading||canAlert)){seen[key]=item.message_id;changed=true;if(!reading)fresh.push(item);}}
            memory=seen;
            if(changed)try{localStorage.setItem(storageKey,JSON.stringify(Object.fromEntries(Object.entries(seen).slice(-300))));}catch{}
            for(const item of fresh.slice(0,2)){
                if(background){
                    if('Notification' in window&&Notification.permission==='granted'){
                        const alert=new Notification('Tin nhắn mới từ '+item.name,{body:item.context+' · Mở website để xem tin nhắn.',tag:'shop-'+keyOf(item)});
                        alert.onclick=()=>{window.focus();location.assign(safeUrl(item.url));alert.close();};
                    }
                } else {
                    for(const existing of Array.from(toastBox.children))if(existing.dataset.key===keyOf(item))existing.remove();
                    const toast=make('article','mn-toast');toast.dataset.key=keyOf(item);
                    const link=make('a','');link.href=safeUrl(item.url);
                    link.append(make('span','mn-toast-label','Bạn có tin nhắn mới'),make('strong','',item.name),make('p','',item.preview),make('span','mn-open','Mở cuộc trò chuyện →'));
                    const dismiss=make('button','mn-toast-close','×');dismiss.type='button';dismiss.setAttribute('aria-label','Ẩn thông báo');dismiss.addEventListener('click',()=>toast.remove());
                    toast.append(link,dismiss);toastBox.prepend(toast);setTimeout(()=>toast.remove(),9000);
                }
            }
        };
        if(navigator.locks?.request)await navigator.locks.request(storageKey,claim);else claim();
    }
    async function refresh() {
        if(busy){again=true;return;}
        busy=true;clearTimeout(timer);
        try {const data=await request({action:'poll'});render(data);await notify(data.items);}
        catch {status.textContent='Đang kết nối lại với hộp thư…';if(!loaded)list.replaceChildren(make('p','mn-empty','Chưa tải được thông báo. Bạn có thể bấm tải lại.'));}
        finally {busy=false;const delay=again?200:(document.hidden?15000:4000);again=false;timer=setTimeout(refresh,delay);}
    }
    function read(kind,thread,upto,log) {
        if(!thread||!upto||!visibleAtBottom(log))return;
        const key=kind+':'+thread;
        if(upto<=(readCursors.get(key)||0))return;
        const previous=pendingReads.get(key);
        if(previous){previous.upto=Math.max(previous.upto,upto);return;}
        const pending={upto};pendingReads.set(key,pending);
        request({action:'read',kind,thread,upto}).then(()=>{
            readCursors.set(key,Math.max(readCursors.get(key)||0,upto));
            document.dispatchEvent(new CustomEvent('shop:messages-read',{detail:{kind,thread}}));refresh();
        }).catch(()=>{}).finally(()=>{pendingReads.delete(key);if(pending.upto>upto)read(kind,thread,pending.upto,log);});
    }
    function desktopState() {
        if(!('Notification' in window)){desktop.hidden=true;return;}
        if(Notification.permission==='granted'){desktop.textContent='Đã bật thông báo máy tính';desktop.disabled=true;}
        else if(Notification.permission==='denied'){desktop.textContent='Thông báo máy tính đang bị chặn';desktop.disabled=true;}
        else {desktop.textContent='Bật thông báo máy tính';desktop.disabled=false;}
    }
    desktop.addEventListener('click',async()=>{if('Notification' in window){try{await Notification.requestPermission();}catch{}desktopState();}});
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    window.addEventListener('focus',refresh);window.addEventListener('online',refresh);
    window.addEventListener('storage',event=>{if(event.key===storageKey)refresh();});
    window.ShopNotifications={read,refresh};desktopState();refresh();
})();
