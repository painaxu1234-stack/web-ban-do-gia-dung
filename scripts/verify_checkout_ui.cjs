'use strict';
// Execute the real, server-rendered checkout script against a minimal DOM fixture.
// This verifies interaction logic; it does not measure visual browser layout.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const html=fs.readFileSync(process.argv[2],'utf8');
const scripts=[...html.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)].map(m=>m[1]);
const source=scripts.find(s=>s.includes("getElementById('checkoutForm')"));
assert.ok(source,'Server-rendered checkout script exists');
const option=html.match(/<option value="QA50"([^>]*)>/)[1];
const voucherData=Object.fromEntries([...option.matchAll(/data-([a-z-]+)="([^"]*)"/g)].map(m=>[m[1].replace(/-([a-z])/g,(_,c)=>c.toUpperCase()),m[2]]));
let checks=0;
function check(ok,label){assert.ok(ok,label);checks++;console.log('PASS '+label);}
function fixture(){
 const fields=new Map();
 const field=id=>{if(!fields.has(id)){const parent={hidden:false};fields.set(id,{value:'',textContent:'',hidden:false,disabled:false,events:{},closest(){return parent;},addEventListener(name,handler){this.events[name]=handler;}});}return fields.get(id);};
 ['checkoutForm','placeOrderBtn','checkoutError','voucher','voucherAvailability','discountDisplay','quotedShippingFee','shippingDisplay','totalDisplay','savedAddress','address'].forEach(field);
 field('voucher').selectedOptions=[{value:'',dataset:{discount:'0'}}];field('voucherAvailability').textContent='Voucher chỉ áp dụng hàng shop.';
 const delivery=field('delivery'),pickup=field('pickup');delivery.value='delivery';pickup.value='pickup';delivery.dataset={shipping:'20',fee:'30000'};pickup.dataset={shipping:'20',fee:'0'};
 let method=delivery,calls=0,redirect='',reply=async()=>({success:true,redirect_url:'/complete'});
 field('checkoutForm').querySelector=()=>method;
 field('checkoutForm').querySelectorAll=selector=>selector.includes(':checked')?[method]:[delivery,pickup];
 const context=vm.createContext({document:{getElementById:field},window:{location:{assign(value){redirect=value;}}},FormData:class{},fetch:async()=>{calls++;return {json:reply};}});
 new vm.Script(source,{filename:'checkout-rendered.js'}).runInContext(context);
 return {field,delivery,pickup,setMethod(value){method=value;value.events.change();},voucher(value){field('voucher').selectedOptions=[value?{value:'QA50',dataset:voucherData}:{value:'',dataset:{discount:'0'}}];field('voucher').events.change();},submit(){return field('checkoutForm').events.submit({preventDefault(){}});},setReply(fn){reply=fn;},get calls(){return calls;},get redirect(){return redirect;}};
}
(async()=>{
 const ui=fixture();
 check(ui.field('totalDisplay').textContent==='730.000đ'&&ui.field('quotedShippingFee').value===30000,'Initial checkout total includes delivery');
 ui.voucher(true);
 check(ui.field('discountDisplay').textContent==='−50.000đ'&&ui.field('totalDisplay').textContent==='680.000đ','Voucher changes the displayed total using the server-provided eligible amount');
 ui.setMethod(ui.pickup);
 check(ui.field('totalDisplay').textContent==='650.000đ'&&ui.field('quotedShippingFee').value===0,'Pickup updates both the displayed and submitted delivery fee');
 ui.setMethod(ui.delivery);ui.voucher(false);
 check(ui.field('totalDisplay').textContent==='730.000đ','Switching back recomputes the total without stale discounts');
 ui.field('savedAddress').events.change({target:{value:'Địa chỉ đã chọn'}});
 check(ui.field('address').value==='Địa chỉ đã chọn','Saved address selection fills the delivery address');
 let resolve;
 ui.setReply(()=>new Promise(done=>{resolve=done;}));
 const pending=ui.submit();await Promise.resolve();await ui.submit();
 check(ui.calls===1&&ui.field('placeOrderBtn').disabled,'A second click cannot submit a duplicate in-flight order');
 resolve({success:true,redirect_url:'/complete'});await pending;
 check(ui.redirect==='/complete','Successful checkout follows the returned order URL');
 const retry=fixture();retry.setReply(async()=>({success:false,message:'Kiểm tra lại tồn kho <img>'}));await retry.submit();
 check(!retry.field('placeOrderBtn').disabled&&!retry.field('checkoutError').hidden&&retry.field('checkoutError').textContent==='Kiểm tra lại tồn kho <img>','Checkout errors show as text and restore the submit button');
 retry.setReply(async()=>({success:true,redirect_url:'/retry-complete'}));await retry.submit();
 check(retry.calls===2&&retry.redirect==='/retry-complete','A corrected order can be retried after validation failure');
 console.log(`Completed ${checks} rendered checkout interaction checks.`);
})().catch(error=>{console.error(error);process.exitCode=1;});
