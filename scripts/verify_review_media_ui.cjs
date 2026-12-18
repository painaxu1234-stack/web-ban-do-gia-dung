'use strict';
// Exercise the shipped uploader with independent products and concurrent selections.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
class Element {
 constructor(){this.children=[];this.events={};this.dataset={};this.value='';this.attributes={};this.classList={add(){},remove(){}};}
 append(...children){this.children.push(...children);}
 after(node){this.following=node;}
 replaceChildren(...children){this.children=children;}
 setAttribute(name,value){this.attributes[name]=value;}
 addEventListener(name,handler){this.events[name]=handler;}
 click(){this.clicks=(this.clicks||0)+1;}
}
const ids={},zones=[],submit=new Element(),form=new Element(),alerts=[];
form.querySelector=selector=>selector==='button[type="submit"]'?submit:{value:'fixture-only'};
ids.reviewForm=form;
const photo=i=>'assets/uploads/review/review_2_1800000000_'+i.toString(16).padStart(16,'0')+'.png';
for(const id of ['1','2']){
 const zone=new Element(),input=new Element();zone.dataset.pid=id;zone.querySelector=()=>input;zone.input=input;
 ids['preview_'+id]=new Element();ids['media_'+id]=new Element();
 ids['media_'+id].value=JSON.stringify([{type:'image',path:photo(Number(id))}]);zones.push(zone);
}
let calls=0,replyMode='success';
const context=vm.createContext({
 document:{getElementById:id=>ids[id],createElement:()=>new Element(),querySelectorAll:()=>zones},
 window:{alert:message=>alerts.push(message)},
 FormData:class{append(){}},
 fetch:async()=>{
  calls++;
  if(replyMode==='error')return {ok:false,json:async()=>({success:false,message:'Không kết nối được'})};
  return {ok:true,json:async()=>({success:true,type:'image',path:replyMode==='invalid'?'../../config/local.php':photo(10+calls)})};
 }
});
new vm.Script(fs.readFileSync(path.join(__dirname,'../assets/js/review-media.js'),'utf8')).runInContext(context);
let checks=0;
function check(value,label){assert.ok(value,label);checks++;console.log('PASS '+label);}
const state=id=>JSON.parse(ids['media_'+id].value);
const remove=id=>ids['preview_'+id].children[0].children[1].events.click();
const select=(index,files)=>{zones[index].input.files=files;zones[index].input.events.change();};
const flush=async()=>{for(let i=0;i<20&&submit.disabled;i++)await new Promise(resolve=>setImmediate(resolve));assert.equal(submit.disabled,false);};
(async()=>{
 check(ids.preview_1.children.length===1&&ids.preview_2.children.length===1,'existing attachments render independently for both products');
 check(ids.preview_1.children[0].children[1].type==='button','removing a photo does not submit the review form');
 remove('1');
 check(state('1').length===0&&state('2').length===1&&ids.preview_2.children.length===1,'removing the first product photo preserves the second product photo');
 check(context.window.removeItem===undefined,'attachment controls do not overwrite a global product handler');
 select(0,Array.from({length:6},()=>({type:'image/png'})));
 let prevented=false;form.events.submit({preventDefault(){prevented=true;}});
 check(submit.disabled&&prevented,'review submission waits while selected files are uploading');
 await flush();
 check(calls===5&&state('1').length===5,'a batch of six images uploads only the five allowed attachments');
 check(state('2')[0].path===photo(2),'uploads for the first product leave the second product state intact');
 remove('1');replyMode='invalid';select(0,[{type:'image/png'}]);await flush();
 check(state('1').length===4&&alerts.some(text=>text.includes('Phản hồi')),'invalid upload paths are rejected without changing the attachment list');
 replyMode='error';select(0,[{type:'image/png'}]);await flush();
 check(state('1').length===4&&submit.disabled===false,'failed uploads keep existing attachments and re-enable submission');
 remove('2');
 check(state('2').length===0&&state('1').length===4,'removing the second product photo leaves the first product photos untouched');
 zones[0].events.click({target:zones[0].input});
 check(!zones[0].input.clicks,'file-input clicks do not recursively reopen the picker');
 let keyPrevented=false;zones[0].events.keydown({key:'Enter',preventDefault(){keyPrevented=true;}});
 check(keyPrevented&&zones[0].input.clicks===1,'the upload picker is available from the keyboard');
 console.log(`Completed ${checks} review attachment UI checks without a browser or network requests.`);
})().catch(error=>{console.error(error);process.exitCode=1;});
