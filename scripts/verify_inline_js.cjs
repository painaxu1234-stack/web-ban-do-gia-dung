'use strict';
// Parse PHP-embedded scripts with neutral server-value stand-ins; no execution.
const fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
if(process.argv[2]){
 const directory=process.argv[2];let blocks=0,pages=0;
 for(const file of fs.readdirSync(directory).filter(name=>name.endsWith('.html'))){
  const html=fs.readFileSync(path.join(directory,file),'utf8'),scripts=[];
  for(const match of html.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/gi)){
   if(/\bsrc\s*=/i.test(match[1])||/type\s*=\s*["']application\//i.test(match[1])||!match[2].trim())continue;
   new vm.Script(match[2],{filename:file});scripts.push(match[2]);blocks++;
  }
  new vm.Script(scripts.join('\n;\n'),{filename:file});pages++;
 }
 console.log(`PASS ${blocks} rendered script blocks parse across ${pages} pages.`);
 process.exit(0);
}
const files=['products/detail.php','checkout.php','auth/login.php','user/resale.php','admin/manage_vouchers.php','includes/invoice_page.php','admin/manage_products.php','admin/manage_brands.php','admin/includes/admin_footer.php'];
let count=0;
for(const filename of files){
 const source=fs.readFileSync(path.join(__dirname,'..',filename),'utf8').replace(/<\?=([\s\S]*?)\?>/g,'0').replace(/<\?php[\s\S]*?\?>/g,'');
 for(const match of source.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/gi)){
  if(/\bsrc\s*=/i.test(match[1]))continue;
  const javascript=match[2];
  if(!javascript.trim())continue;
  new vm.Script(javascript,{filename});count++;
 }
}
console.log(`PASS ${count} inline JavaScript blocks parse across ${files.length} templates.`);
