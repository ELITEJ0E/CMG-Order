import test from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {randomUUID} from 'node:crypto';
import {voiceSuggestions} from '../src/voice-parser.js';
import {getBrand} from '../src/data.js';
const fire=getBrand('firebird').products;
test('voice quantity and modifier resolve only against the selected brand',()=>{
  const p=voiceSuggestions('I want two piece chicken burger with cheese',fire);
  assert.deepEqual(p,{suggestions:[{id:'f03',name:'Crispy Chicken Burger',qty:2,options:{extras:['cheese']},missing:[],needsReview:false}],warnings:[]});
  assert.equal(voiceSuggestions('two chicken burgers',getBrand('yitcha').products).suggestions.length,0);
});
test('voice finds multiple items and requires missing options',()=>{
  const result=voiceSuggestions('two chicken burgers with cheese and one iced lemon tea',fire);
  assert.deepEqual(result.suggestions.map(x=>[x.id,x.qty]),[['f03',2],['f05',1]]);
  assert.deepEqual(result.suggestions[1].missing,['Sweetness']);
  assert.equal(voiceSuggestions('a chicken burger without pickles',fire).suggestions[0].needsReview,true);
  assert.equal(voiceSuggestions('999 chicken burgers',fire).suggestions.length,0);
});
test('demo server dispatch, redaction, credentials, retries, and status isolation', async t=>{
  const port=44000+Math.floor(Math.random()*1000);
  const server=spawn(process.execPath,['scripts/serve.mjs'],{env:{...process.env,PORT:String(port),HOST:'127.0.0.1',CMG_KITCHEN_PIN:'test-pin'},stdio:['ignore','pipe','pipe']});
  t.after(()=>server.kill());
  await once(server.stdout,'data');
  const request=(route,opts)=>fetch('http://127.0.0.1:'+port+route,opts);
  assert.equal((await request('/kitchen/')).status,200);
  assert.equal((await request('/menu?outlet=yitcha-kd&table=8')).status,200);
  assert.equal((await request('/api/demo/kitchen')).status,401);
  const body={id:randomUUID(),ref:'CMG-100004',brandId:'firebird',outletId:'firebird-pj',orderType:'dinein',table:8,items:[{productId:'f03',qty:2,options:{extras:['cheese']}}],customer:{name:'do not share'}};
  const token=randomUUID();
  const opts={method:'POST',headers:{'content-type':'application/json','x-order-token':token},body:JSON.stringify(body)};
  assert.equal((await request('/api/demo/orders',opts)).status,201);
  assert.equal((await request('/api/demo/orders',opts)).status,200);
  const headers={'x-kitchen-pin':'test-pin'};
  const {orders}=await (await request('/api/demo/kitchen',{headers})).json();
  assert.equal(orders.length,1);
  assert.deepEqual(orders[0].items[0],{name:'Crispy Chicken Burger',qty:2,choices:['Cheddar'],note:''});
  assert.equal(orders[0].customer,undefined);
  assert.equal((await request('/api/demo/orders/'+body.id)).status,404);
  const patch=(status,auth=headers)=>request('/api/demo/orders/'+body.id+'/status',{method:'PATCH',headers:{...auth,'content-type':'application/json'},body:JSON.stringify({status})});
  assert.equal((await patch('confirmed',{})).status,401);
  assert.equal((await patch('ready')).status,409);
  for(const status of ['confirmed','preparing','ready','completed'])assert.equal((await patch(status)).status,200);
  const tracking = await (await request('/api/demo/orders/'+body.id,{headers:{'x-order-token':token}})).json();
  assert.equal(tracking.status,'completed');
  const invalid={...body,id:randomUUID(),outletId:'yitcha-kd'};
  assert.equal((await request('/api/demo/orders',{...opts,body:JSON.stringify(invalid)})).status,400);
  const pickup={...body,id:randomUUID(),orderType:'pickup'};
  assert.equal((await request('/api/demo/orders',{...opts,body:JSON.stringify(pickup)})).status,201);
  const snapshot=await (await request('/api/demo/kitchen',{headers})).json();
  assert.equal(snapshot.orders.find(x=>x.id===pickup.id).table,null);
});
test('a QR link cannot move an existing basket to another outlet or table', async()=>{
  globalThis.location=new URL('http://localhost/menu?outlet=firebird-pj&table=8');
  globalThis.localStorage={getItem:()=>null,setItem:()=>{}};
  try{
    const {state,parseQr,addLine}=await import('../src/store.js');
    const burger=fire.find(x=>x.id==='f03');
    assert.equal(addLine(burger,2,{extras:['cheese']}).ok,true);
    assert.equal(parseQr('/menu?outlet=firebird-pj&table=9').conflict,true);
    assert.equal(parseQr('/menu?outlet=green-kl&table=8').conflict,true);
    assert.equal(parseQr('/menu?outlet=invalid&table=8').ok,false);
    assert.equal(state.table,8);
    assert.equal(state.brandId,'firebird');
    assert.equal(state.cart.length,1);
  }finally{
    delete globalThis.location;
    delete globalThis.localStorage;
  }
});
