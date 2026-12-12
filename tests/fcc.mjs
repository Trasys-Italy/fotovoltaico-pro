import assert from 'node:assert/strict';
import {estimate,payment} from '../src/lib/fcc.mjs';
const p={f1:65000,f2:35000,f3:20000,yield:1200,area:600,density:.2,target:100,direct:60,price:.2,exportPrice:.08,unitCost:1000,maintenance:1000,fixed:2000,capacity:50,cycles:200,efficiency:90,batteryCost:500,cerShare:0,cerRate:0};
const a=estimate(p),b=estimate(p,true);
assert.equal(a.kwp,100);assert.equal(a.production,120000);assert.equal(a.used,72000);assert.equal(b.delivered,9000);assert.equal(b.exported,38000);assert.equal(b.grid,39000);assert.equal(b.used+b.grid,b.consumption);assert.equal(b.self+b.charged+b.exported,b.production);
assert.equal(payment(12000,0,12),1000);assert.throws(()=>estimate({...p,yield:''}));assert.throws(()=>estimate({...p,direct:101}));assert.throws(()=>payment(100,0,0));assert.equal(estimate({...p,area:100}).kwp,20);
console.log('FCC synthetic checks passed');

const {billAnalysis}=await import('../src/lib/fcc.mjs');
const bill={f1:65000,f2:35000,f3:20000,billF1:5000,billF2:3000,billF3:2000,billTotal:3050,billVat:22,billMode:'standard'};
const quick=billAnalysis(bill);
assert.equal(quick.average,.25);assert.equal(quick.price,.25);assert.equal(quick.fixed,0);assert.equal(quick.annualCost,30000);
const fastBill=billAnalysis({...bill,billMode:'fast'});assert.deepEqual(fastBill,quick);
assert.throws(()=>billAnalysis({...bill,billMode:'advanced',billFixed:2500,billPower:100}));
assert.throws(()=>billAnalysis({...bill,billF1:0,billF2:0,billF3:0}));

const {sizingAnalysis,commercialAnalysis,financeAnalysis}=await import('../src/lib/fcc.mjs');
const newer={...bill,plantCost:80000,area:400,sqm:5,shade:0,yield:1250,schedule:'day',cer:'no',unitCost:1000,maintenance:500,batteryCost:500,advance:0,months:120,rate:5,leaseRate:5,residual:1,taxDirect:'',taxFinance:'',taxLease:''};
const s=sizingAnalysis(newer);assert.equal(s.kwp,80);assert.equal(s.production,100000);assert(Math.abs(s.self+s.exported-s.production)<1e-6);assert(Math.abs(s.self+s.grid-s.consumption)<1e-6);
assert(Math.abs(s.withStorage.used+s.withStorage.exported+s.withStorage.loss-s.production)<1e-6);
const c=commercialAnalysis(newer,s);assert.equal(c.cer,0);assert(commercialAnalysis({...newer,cer:'yes'},s).cer>0);assert.equal(c.benefit,c.saving+c.gse-c.maintenance);assert(financeAnalysis(newer,c).length>4);

assert.equal(commercialAnalysis({...newer,gseRate:0,cerEffective:0,cer:'yes'},s).gse,0);assert.equal(commercialAnalysis({...newer,cer:'yes',cerEffective:.03},s).cer,s.exported*.03);assert.equal(commercialAnalysis({...newer,cer:'no',cerEffective:.03},s).cer,0);assert.throws(()=>commercialAnalysis({...newer,gseRate:-1},s));assert(!financeAnalysis({...newer,purchase:'direct'},c).some(([label])=>/Leasing|Finanziamento/.test(label)));assert(!financeAnalysis({...newer,purchase:'lease'},c).some(([label])=>/Finanziamento/.test(label)));assert(!financeAnalysis({...newer,purchase:'finance',residual:undefined},c).some(([label])=>/Leasing/.test(label)));

const large={...newer,f1:250000,area:2000,over100:'no'};const capped=sizingAnalysis(large);assert.equal(capped.kwp,100);assert.equal(capped.capped,true);const uncapped=sizingAnalysis({...large,over100:'yes'});assert(uncapped.kwp>100);assert.equal(commercialAnalysis(large,uncapped).connectionPending,true);const conn=commercialAnalysis({...large,connectionCost:30000},uncapped);assert.equal(conn.connectionCost,30000);assert.equal(conn.investment,large.plantCost+30000);assert.equal(commercialAnalysis({...large,connectionCost:30000},capped).connectionCost,0);assert.equal(commercialAnalysis({...large,connectionCost:0},uncapped).connectionPending,false);

const {monthlyInstallment}=await import('../src/lib/fcc.mjs');assert.match(monthlyInstallment({...newer,purchase:'direct'},c),/Non prevista/);assert.match(monthlyInstallment({...newer,purchase:'finance'},c),/indicativa/);assert.equal(monthlyInstallment({...newer,purchase:'finance',rate:''},c),'Da definire');

const {consumptionTotal}=await import('../src/lib/fcc.mjs');
assert.equal(consumptionTotal(newer),120000);assert.equal(consumptionTotal(newer,true),10000);
assert.equal(consumptionTotal({...newer,f1:'1234.5',f2:'100.25',f3:'0'}),1334.75);assert.throws(()=>consumptionTotal({...newer,f2:''}));assert.throws(()=>consumptionTotal({...newer,f2:'1.234,56'}));
for(const schedule of ['day','extended','continuous','evening'])for(const area of [25,400,2000])for(const over100 of ['no','yes'])for(const billMode of ['standard','fast']){const p={...newer,schedule,area,over100,billMode,billFixed:100,billPower:150,connectionCost:0,purchase:'finance'},b=billAnalysis(p),s=sizingAnalysis(p);assert.equal(s.consumption,b.annual);for(const storage of [false,true]){const v=commercialAnalysis(p,s,storage);assert(Math.abs(v.used+v.grid-b.annual)<1e-6);assert(Math.abs(v.used+v.exported+(storage?s.withStorage.loss:0)-s.production)<1e-6);assert(v.saving<=b.annualCost+1e-6);assert(Math.abs(v.benefit-(v.saving+v.gse+v.cer-v.maintenance))<1e-6);assert(Math.abs((b.net-v.saving*b.period/b.annual)+v.saving*b.period/b.annual-b.net)<1e-6);assert.match(monthlyInstallment(p,v),/indicativa/);}}
console.log('FCC annual/period totals and 96 commercial scenario checks passed');

const manual=sizingAnalysis({...newer,desiredKwp:50});assert.equal(manual.kwp,50);assert.equal(manual.recommended,80);assert.equal(manual.production,62500);assert.equal(commercialAnalysis({...newer,plantCost:50000},manual).investment,50000);assert.throws(()=>sizingAnalysis({...newer,desiredKwp:81}));assert.throws(()=>sizingAnalysis({...large,desiredKwp:101}));assert.equal(sizingAnalysis({...large,over100:'yes',desiredKwp:150}).kwp,150);assert.equal(sizingAnalysis({...newer,area:1000,desiredKwp:120}).kwp,120);assert.throws(()=>sizingAnalysis({...newer,desiredKwp:0}));

for(const schedule of ['day','extended','continuous','evening'])for(const desiredKwp of [10,50,80]){const p={...newer,schedule,desiredKwp,plantCost:96000},s=sizingAnalysis(p),b=billAnalysis(p);for(const [storage,key] of [[false,'without'],[true,'withBattery']]){const v=commercialAnalysis(p,s,storage);assert(Math.abs(s.bands.reduce((a,x)=>a+x[key],0)-v.used)<1e-6);assert(Math.abs(s.bands.reduce((a,x)=>a+x[key]*b.price,0)-v.saving)<1e-6);assert(s.bands.every(x=>x[key]>=0&&x[key]<=x.consumption+1e-6));assert.equal(v.investment,96000+(storage?s.capacity*p.batteryCost:0));}}

const weekend={...newer,f1:40000,f2:40000,f3:60000,area:600,desiredKwp:80};const A=sizingAnalysis({...weekend,schedule:'day'}),B=sizingAnalysis({...weekend,schedule:'extended'}),C=sizingAnalysis({...weekend,schedule:'continuous'});assert(B.bands[1].without>A.bands[1].without);assert(C.bands[2].without>B.bands[2].without);assert(C.self>A.self);assert(C.exported<A.exported);console.log('Weekend profile checks passed');

for(const area of [5,50,500,5000]){const tiny={...newer,f1:10,f2:5,f3:5,area,yield:1250,sqm:5};const s=sizingAnalysis(tiny);assert.equal(s.recommended,0.1);assert.equal(s.kwp,0.1);assert.equal(s.consumption,20);}
assert.throws(()=>sizingAnalysis({...newer,area:0.1}),/Superficie insufficiente/);assert.throws(()=>sizingAnalysis({...newer,desiredKwp:0}),/potenza desiderata/i);

const {parseItalianNumber}=await import('../src/lib/fcc.mjs');assert.equal(parseItalianNumber('35.125'),35125);assert.equal(parseItalianNumber('37.275'),37275);assert.equal(parseItalianNumber('62.025'),62025);assert.equal(parseItalianNumber('1.234,56'),1234.56);assert.equal(parseItalianNumber('35,125'),35.125);assert.equal(parseItalianNumber('5100'),5100);assert.throws(()=>parseItalianNumber('35.12'));assert.throws(()=>parseItalianNumber('1,234.56'));
const reported={...newer,schedule:'evening',f1:35125,f2:37275,f3:62025,billF1:3650,billF2:4075,billF3:6800,billTotal:5100};assert.equal(billAnalysis(reported).annual,134425);assert.equal(billAnalysis(reported).period,14525);assert(Math.abs(billAnalysis(reported).annualCost-5100/1.22/14525*134425)<1e-6);assert(sizingAnalysis(reported).kwp>0);

const {residualAmount,installmentAmount}=await import('../src/lib/fcc.mjs');assert.equal(residualAmount({purchase:'lease',residual:1},{investment:73500}),735);assert.equal(residualAmount({purchase:'rental',residual:5},{investment:73500}),3675);assert.equal(installmentAmount({purchase:'rental',rentalMonthly:1200},{investment:73500}),1200);assert.throws(()=>residualAmount({purchase:'lease',residual:101},{investment:73500}));assert.equal(sizingAnalysis({...newer,area:300,desiredKwp:58.05}).kwp,58.05);

const {fastDirect}=await import('../src/lib/fcc.mjs');assert.deepEqual(fastDirect([35125,37275,62025],65963.12),[28100,7455,12405]);assert.deepEqual(fastDirect([23595,15650,23474],21648.37).map(v=>Math.round(v*100)/100),fastDirect([23595,15650,23474],21648.37).map(v=>Math.round(v*100)/100));const close=(a,b)=>assert(Math.abs(a-b)<1e-6);close(fastDirect([23595,15650,23474],21648.37).reduce((a,b)=>a+b,0),21648.37);close(fastDirect([0,0,0],100).reduce((a,b)=>a+b,0),0);const fastCase=sizingAnalysis({...reported,billMode:'fast',area:300,desiredKwp:58.05,yield:65963.12/58.05});close(fastCase.self,47960);close(fastCase.exported,18003.12);close(fastCase.self+fastCase.grid,134425);close(fastCase.withStorage.used+fastCase.withStorage.exported+fastCase.withStorage.loss,fastCase.production);close(sizingAnalysis({...reported,billMode:'fast',schedule:'continuous',area:300,desiredKwp:58.05,yield:65963.12/58.05}).self,fastCase.self);

// Shared prudential ceiling, preserving lower estimates and every energy balance.
for(const [demand,production] of [[[35125,37275,62025],65963.12],[[23595,15650,23474],21648.37],[[58660,21124,30322],19652.58]])for(const billMode of ['standard','fast'])for(const schedule of ['day','extended','continuous']){
 const p={...newer,billMode,schedule,f1:demand[0],f2:demand[1],f3:demand[2],area:600,desiredKwp:50,yield:production/50};
 const s=sizingAnalysis(p);close(s.self,Math.min(s.rawSelf,production*.9));assert(s.self<=production*.9+1e-6);close(s.self+s.exported,production);close(s.self+s.grid,s.consumption);close(s.bands.reduce((a,b)=>a+b.without,0),s.self);close(s.withStorage.used+s.withStorage.exported+s.withStorage.loss,production);close(s.withStorage.used+s.withStorage.grid,s.consumption);assert(s.bands.every(b=>b.without<=b.consumption+1e-6&&b.withBattery<=b.consumption+1e-6));}
console.log('Shared prudential limit verified on three reference cases');

// Synthetic data only: real commercial rates are kept in the private database.
{const {installmentAmount,financeAnalysis}=await import('../src/lib/fcc.mjs');const p={purchase:'lease',desiredKwp:'100',dllKwp:'100',dllPrice:'96000',dllAmount:'2700',dllPeriod:'quarterly',dllFee:'300',dllVersion:'fixture',dllAssistance:'1',dllFiscalReference:'500'};const v={investment:96000,connectionPending:false};assert.equal(installmentAmount(p,v),900);assert.equal(installmentAmount(p,{...v,investment:97000}),null);assert.equal(installmentAmount({...p,dllPeriod:'monthly'},v),2700);assert(financeAnalysis(p,v).some(([k,val])=>k==='Assistenza da listino'&&val==='Inclusa'));}

{const {savingsAnalysis}=await import('../src/lib/fcc-savings.mjs');const {sizingAnalysis,commercialAnalysis}=await import('../src/lib/fcc.mjs');const p={f1:65000,f2:35000,f3:20000,billF1:5000,billF2:3000,billF3:2000,billTotal:3050,billVat:22,billMode:'standard',sqm:5,shade:0,yield:1200,area:600,over100:'no',schedule:'day',gseRate:.08,cerEffective:.025,cer:'yes'};const s=sizingAnalysis(p);for(const storage of [false,true]){const a=savingsAnalysis(p,s,storage),b=commercialAnalysis(p,s,storage,true);assert.equal(a.saving,b.saving);assert.equal(a.gse,b.gse);assert.equal(a.cer,b.cer);assert(!('investment' in a));assert(!('maintenance' in a));}}
