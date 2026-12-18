'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
let active=null,focused=true;
class Node {
    constructor(){this.children=[];this.dataset={};this.attributes={};this.style={};this.handlers={};this.hidden=false;this.visible=true;}
    set textContent(value){this.text=String(value);this.children=[];}
    get textContent(){return (this.text||'')+this.children.map(node=>node.textContent||'').join('');}
    set innerHTML(_){throw new Error('Notification content must stay plain text');}
    append(...nodes){for(let node of nodes){if(typeof node==='string')node={textContent:node};node.parent=this;this.children.push(node);}}
    prepend(node){node.parent=this;this.children.unshift(node);}
    replaceChildren(...nodes){this.text='';this.children=[];this.append(...nodes);}
    remove(){if(this.parent)this.parent.children=this.parent.children.filter(node=>node!==this);}
    setAttribute(key,value){this.attributes[key]=value;}
    getAttribute(key){return this.attributes[key];}
    addEventListener(key,fn){(this.handlers[key]??=[]).push(fn);}
    contains(node){return node===this||this.children.some(child=>child.contains?.(node));}
    getClientRects(){return this.visible?[{}]:[];}
    getBoundingClientRect(){return {top:20,bottom:420,right:900};}
    focus(){active=this;}
}
const ids=Object.fromEntries(['messageNotifications','mnTrigger','mnBadge','mnPanel','mnList','mnSummary','mnStatus','mnDesktop','mnClose','mnRefresh'].map(id=>[id,new Node()]));
ids.messageNotifications.dataset={user:'3',endpoint:'/shop/ajax/notifications.php',csrf:'test-only'};
ids.mnPanel.hidden=true;
const body=new Node(),storage=new Map(),requests=[],pendingReads=[],desktopAlerts=[];
let writes=0,pollData={total:0,items:[]};
class DesktopNotification {
    static permission='default';
    constructor(title,options){desktopAlerts.push({title,...options});}
    static async requestPermission(){return 'default';}
}
const document={body,title:'Shop',hidden:false,hasFocus:()=>focused,get activeElement(){return active;},
    getElementById:id=>ids[id]||null,createElement:()=>new Node(),addEventListener(){},dispatchEvent(){}};
const context={document,URL,AbortController,Notification:DesktopNotification,innerWidth:1366,innerHeight:900,
    location:{href:'http://localhost/shop/index.php',origin:'http://localhost',assign(){}},
    navigator:{locks:{request:async(_,fn)=>fn()}},
    localStorage:{getItem:key=>storage.get(key),setItem:(key,value)=>{writes++;storage.set(key,value);}},
    setTimeout:()=>1,clearTimeout(){},addEventListener(){},focus(){},CustomEvent:class{},
    fetch:async(_,options)=>{
        const payload=JSON.parse(options.body);requests.push(payload);
        if(payload.action==='read')return new Promise(resolve=>pendingReads.push(()=>resolve({ok:true,json:async()=>({success:true})})));
        return {ok:true,json:async()=>({success:true,...pollData})};
    }};
context.window=context;
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/js/message-notifications.js'),'utf8'),context);
const tick=()=>new Promise(resolve=>setImmediate(resolve));
const item=(thread,id,preview='A private message')=>({kind:'market',thread_id:thread,message_id:id,count:1,name:'@sender',context:'Used appliance',preview,at:Date.now(),url:'/shop/user/messages.php?thread='+thread});
const toasts=()=>body.children.find(node=>node.className==='mn-toasts').children;
(async()=>{
    await tick();
    pollData={total:2,items:[item(1,10,'<img src=x onerror=alert(1)>'),item(2,20)]};
    await context.ShopNotifications.refresh();
    assert.equal(toasts().length,2);assert.equal(ids.mnBadge.textContent,'2');assert.equal(document.title,'(2) Shop');
    assert.ok(toasts()[1].textContent.includes('<img src=x onerror=alert(1)>'));
    const firstWrites=writes;
    await context.ShopNotifications.refresh();
    assert.equal(writes,firstWrites,'unchanged polls must not trigger cross-tab storage loops');
    assert.equal(toasts().length,2,'same messages must not produce duplicate toasts');
    pollData={total:0,items:[]};await context.ShopNotifications.refresh();
    assert.equal(toasts().length,0,'all stale toast nodes must be removed');assert.equal(document.title,'Shop');
    document.hidden=true;focused=false;pollData={total:1,items:[item(3,30)]};
    await context.ShopNotifications.refresh();assert.equal(toasts().length,0);assert.equal(writes,firstWrites);
    document.hidden=false;focused=true;await context.ShopNotifications.refresh();assert.equal(toasts().length,1,'unseen hidden-tab messages must surface upon return');
    document.hidden=true;focused=false;DesktopNotification.permission='granted';pollData={total:1,items:[item(4,40,'Secret preview')]};
    await context.ShopNotifications.refresh();await context.ShopNotifications.refresh();
    assert.equal(desktopAlerts.length,1);assert.ok(!desktopAlerts[0].body.includes('Secret preview'),'desktop alerts must not expose the private message body');
    const log=new Node();log.scrollHeight=600;log.clientHeight=300;log.scrollTop=0;
    context.ShopNotifications.read('market',4,40,log);assert.equal(pendingReads.length,0,'hidden tabs cannot mark messages read');
    document.hidden=false;focused=true;context.ShopNotifications.read('market',4,40,log);assert.equal(pendingReads.length,0,'reading old history cannot mark unseen messages read');
    log.scrollTop=300;context.ShopNotifications.read('market',4,40,log);context.ShopNotifications.read('market',4,45,log);
    assert.equal(pendingReads.length,1,'read acknowledgements should coalesce while a request is pending');
    pendingReads.shift()();await tick();assert.equal(pendingReads.length,1);assert.equal(requests.filter(x=>x.action==='read').at(-1).upto,45);
    pendingReads.shift()();await tick();context.ShopNotifications.read('market',4,40,log);assert.equal(pendingReads.length,0);
    console.log('PASS notification deduplication, cross-tab storage stability, safe previews, hidden-tab delivery, desktop privacy and visible-only read acknowledgements');
})().catch(error=>{console.error(error);process.exitCode=1;});
