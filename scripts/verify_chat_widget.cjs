'use strict';
// DOM and transport fakes exercise the widget without a browser or network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {webcrypto} = require('node:crypto');

let focused;
class Element {
    constructor(tag = 'div') {
        this.tag = tag;
        this.children = [];
        this.handlers = {};
        this.attributes = {};
        this.dataset = {};
        this.hidden = false;
        this.value = '';
        this.className = '';
        this.classList = {add: name => { this.className += ' ' + name; }};
    }
    append(...items) {
        for (const item of items) {
            if (typeof item === 'string') this.children.push({textContent:item});
            else { item.parent = this; this.children.push(item); }
        }
    }
    set textContent(text) { this.text = text; this.children = []; }
    get textContent() { return (this.text || '') + this.children.map(child => child.textContent).join(''); }
    set innerHTML(value) { throw new Error('Unsafe markup: ' + value); }
    setAttribute(name, value) { this.attributes[name] = value; }
    focus() { focused = this; }
    addEventListener(name, fn) { (this.handlers[name] ??= []).push(fn); }
    event(name, extra = {}) {
        for (const fn of this.handlers[name] || []) fn({preventDefault(){}, ...extra});
    }
    requestSubmit() { this.event('submit'); }
    replaceChildren() { this.children = []; }
    remove() { this.parent.children = this.parent.children.filter(element => element !== this); }
}

const names = ['shopChat','chatPanel','chatOpen','chatClose','chatHandoff','chatStatus','chatNotice','chatRetry','chatMessages','chatInput','chatSend','chatForm'];
const ids = Object.fromEntries(names.map(id => [id, new Element()]));
const shortcut = new Element('button');
shortcut.dataset.question = 'Theo dõi đơn hàng';
ids.shopChat.querySelectorAll = () => [shortcut];
ids.shopChat.dataset = {endpoint:'/shop/ajax/chat.php', products:'/shop/products/detail.php?id=', csrf:'test-token'};
ids.chatPanel.hidden = true;
const external = new Element('button');
const requests = [];
let poll;
const context = {
    document:{
        getElementById:id => ids[id], querySelectorAll:() => [external],
        createElement:tag => new Element(tag), createTextNode:text => ({textContent:text})
    },
    crypto:webcrypto, AbortController, setTimeout, clearTimeout,
    setInterval:fn => { poll = fn; return 1; },
    clearInterval:() => { poll = null; },
    fetch:(_, options) => new Promise(resolve => requests.push({payload:JSON.parse(options.body), resolve}))
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/js/chatbox.js'), 'utf8'), context);
const tick = () => new Promise(resolve => setImmediate(resolve));
const entry = (id, role, text, products = []) => ({id, role, text, products, at:Date.now()});

async function answer(thread, state = 'bot', messages = [], version = 1) {
    const request = requests.shift();
    assert.ok(request);
    request.resolve({ok:true, json:async () => ({success:true, thread:{id:thread, state, messages, version, more:false}})});
    await tick();
}

(async () => {
    external.event('click');
    assert.equal(focused, ids.chatInput);
    assert.equal(requests[0].payload.action, 'sync');
    await answer(0, 'bot', [], 0);
    assert.match(ids.chatMessages.textContent, /Chào bạn/);
    ids.chatInput.value = '<img src=x>';
    ids.chatForm.event('submit');
    assert.equal(requests[0].payload.csrf, 'test-token');
    assert.equal(requests[0].payload.message, '<img src=x>');
    assert.match(requests[0].payload.key, /^[a-f0-9]{32}$/);
    assert.equal(ids.chatSend.disabled, true);
    ids.chatForm.event('submit');
    assert.equal(requests.length, 1);
    const first = entry(1, 'customer', '<img src=x>');
    const bot = entry(2, 'bot', '<script>literal</script>', [{id:91, name:'Nồi cơm', price:500000}, {id:'javascript:bad', price:2}]);
    await answer(4, 'bot', [first, bot]);
    assert.match(ids.chatMessages.textContent, /<script>literal<\/script>/);
    const links = ids.chatMessages.children[1].children.at(-1).children.filter(child => child.tag === 'a');
    assert.equal(links.length, 1);
    assert.equal(links[0].href, '/shop/products/detail.php?id=91');
    assert.equal(requests[0].payload.after, 2);
    await answer(4);

    ids.chatHandoff.event('click');
    assert.equal(requests[0].payload.action, 'handoff');
    const inQueue = entry(3, 'bot', 'Vui lòng chờ nhân viên');
    await answer(4, 'waiting', [inQueue]);
    assert.equal(ids.chatStatus.textContent, 'Đang chờ nhân viên');
    assert.equal(ids.chatHandoff.disabled, true);
    assert.equal(shortcut.disabled, true);
    await answer(4, 'waiting');

    poll();
    const staff = entry(4, 'staff', 'Shop đã tiếp nhận.');
    await answer(4, 'staff', [staff]);
    assert.match(ids.chatMessages.textContent, /Nhân viên Gia Dụng ShopShop đã tiếp nhận/);
    assert.equal(ids.chatSend.disabled, false);

    ids.chatInput.value = 'Xin kiểm tra giúp';
    ids.chatInput.event('keydown', {key:'Enter', shiftKey:true});
    ids.chatInput.event('keydown', {key:'Enter', isComposing:true});
    assert.equal(requests.length, 0);
    ids.chatInput.event('keydown', {key:'Enter'});
    const lost = requests.shift();
    lost.resolve({ok:false,json:async () => ({success:false,message:'Mất kết nối'})});
    await tick();
    assert.equal(ids.chatRetry.hidden, false);
    await answer(4, 'staff');
    ids.chatRetry.event('click');
    assert.equal(requests[0].payload.key, lost.payload.key);
    await answer(4, 'staff', [entry(5, 'customer', lost.payload.message)]);
    await answer(4, 'staff');
    assert.equal(ids.chatMessages.textContent.split('Xin kiểm tra giúp').length, 2);
    ids.chatPanel.event('keydown', {key:'Escape'});
    assert.equal(ids.chatPanel.hidden, true);
    assert.equal(focused, external);
    assert.equal(poll, null);
    console.log('PASS: chat open, input focus, plain text, validated links, handoff, polling, retry and keyboard behavior');
})().catch(error => { console.error(error); process.exitCode = 1; });
