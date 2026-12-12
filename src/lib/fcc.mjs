export function estimate(p, storage=false) {
  const num=(key)=>{const v=p[key]; if(v===''||v==null||!Number.isFinite(Number(v))||Number(v)<0)throw Error('Dato non valido: '+key);return Number(v)};
  const consumption=num('f1')+num('f2')+num('f3'), yieldKwh=num('yield'), area=num('area'), density=num('density'), target=num('target')/100;
  const direct=num('direct')/100, price=num('price'), exportPrice=num('exportPrice'), unitCost=num('unitCost'), maintenance=num('maintenance'), fixed=num('fixed');
  if(!consumption||!yieldKwh||!density||!area||target<=0||target>1||direct>1||density>1||!unitCost)throw Error('Verificare consumi, superficie, resa, densità, costo e percentuali.');
  const kwp=Math.floor(Math.min(consumption*target/yieldKwh,area*density)*10)/10;
  if(!kwp)throw Error('Superficie o potenza insufficiente.');
  const production=kwp*yieldKwh, self=Math.min(consumption,production*direct);
  const capacity=storage?num('capacity'):0, cycles=storage?num('cycles'):0, efficiency=storage?num('efficiency')/100:0;
  if(efficiency>1||cycles>366)throw Error('Verificare rendimento e cicli annui equivalenti.');
  const charged=efficiency>0?Math.min(production-self,capacity*cycles,(consumption-self)/efficiency):0;
  const delivered=charged*efficiency, used=self+delivered, exported=Math.max(0,production-self-charged), grid=consumption-used;
  const cerShare=num('cerShare')/100, cerRate=num('cerRate');
  if(cerShare>1)throw Error('Quota CER non valida.');
  const shared=exported*cerShare, revenue=exported*exportPrice+shared*cerRate;
  const investment=kwp*unitCost+(storage?capacity*num('batteryCost'):0);
  const before=consumption*price+fixed, after=grid*price+fixed, benefit=before-after+revenue-maintenance;
  const range=[benefit*.85,benefit*1.15].sort((a,b)=>a-b);
  return {consumption,kwp,production,self,charged,delivered,used,exported,grid,shared,revenue,investment,before,after,benefit,range,payback:benefit>0?investment/benefit:null,coverage:used/consumption};
}
export function payment(principal, annualRate, months, residual=0){
  if(![principal,annualRate,months,residual].every(Number.isFinite)||principal<0||annualRate<0||months<1||!Number.isInteger(months)||residual<0||residual>principal)throw Error('Condizioni finanziarie non valide.');
  const r=annualRate/1200;
  return r===0?(principal-residual)/months:(principal-residual*Math.exp(-months*Math.log1p(r)))*r/(-Math.expm1(-months*Math.log1p(r)));
}

// Italian numeric input: dots group thousands, comma separates decimals.
export function parseItalianNumber(value){
 const s=String(value??'').trim();
 if(!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/.test(s))throw Error('Formato numerico non valido: usare il punto per le migliaia e la virgola per i decimali.');
 const n=Number(s.replace(/\./g,'').replace(',','.'));if(!Number.isFinite(n))throw Error('Valore numerico non valido.');return n;
}
export function consumptionTotal(p,period=false){return (period?['billF1','billF2','billF3']:['f1','f2','f3']).reduce((sum,key)=>sum+read(p,key),0);}
export function billAnalysis(p) {
 const read=(key)=>{const v=p[key];if(v==null||String(v).trim()===''||!Number.isFinite(Number(v))||Number(v)<0)throw Error('Compilare correttamente i dati della bolletta.');return Number(v)};
 const annual=consumptionTotal(p);
 const period=consumptionTotal(p,true);
 const gross=read('billTotal'), vat=read('billVat');
 if(annual<=0||period<=0||gross<=0||![10,22].includes(vat))throw Error('Inserire consumi e importo della bolletta maggiori di zero.');
 const net=gross/(1+vat/100);
 if(!['quick','standard','fast'].includes(p.billMode))throw Error('Modalità bolletta non valida.');
 return {annual,period,net,average:net/period,price:net/period,fixed:0,annualCost:net/period*annual,advanced:false};
}

export const FCC_ASSUMPTIONS=Object.freeze({gseRate:.08,cerShare:.5,cerRate:.05,efficiency:.9,cycles:200,directLimit:.9});
const read=(p,k)=>{if(p[k]==null||String(p[k]).trim()===''||!Number.isFinite(Number(p[k]))||Number(p[k])<0)throw Error('Dato non valido: '+k);return Number(p[k])};
// Representative week: annual band totals are preserved; no measured hourly load.
export function weeklyDirect(demand,production,schedule){
 const days={day:5,extended:6,continuous:7,evening:5}[schedule];if(!days)throw Error('Operatività azienda non valida.');
 const slots=[],weights=[0,0,0];let solarTotal=0;
 for(let d=0;d<7;d++)for(let h=0;h<24;h++){
  const band=d===6?2:d===5?(h>=7&&h<23?1:2):h>=8&&h<19?0:h>=7&&h<23?1:2;
  const active=d<days&&(schedule==='evening'?h>=17&&h<24:h>=8&&h<19);
  const weight=active?1:.15;
  const solar=h>=7&&h<19?Math.sin(Math.PI*(h+.5-7)/12):0;
  slots.push({band,weight,solar});weights[band]+=weight;solarTotal+=solar;
 }
 const result=[0,0,0];
 for(const {band,weight,solar} of slots)result[band]+=Math.min(demand[band]*weight/weights[band],production*solar/solarTotal);
 return result;
}
export function fastDirect(demand,production){
 const potential=demand.map((v,i)=>v*[.8,.2,.2][i]);
 const total=potential.reduce((a,b)=>a+b,0);
 const scale=total>0?Math.min(1,production/total):0;
 return potential.map(v=>v*scale);
}
export function sizingAnalysis(p){
 const consumption=consumptionTotal(p),sqm=read(p,'sqm'),area=read(p,'area'),shade=read(p,'shade'),yieldKwh=read(p,'yield')*(1-shade/100);
 if(!consumption||!sqm||!area||yieldKwh<=0||shade>=100)throw Error('Verificare consumi, superficie e producibilità.');
 const needed=consumption/yieldKwh,max=area/sqm,limited=p.over100==='no',capped=limited&&Math.min(needed,max)>100,maxAllowed=Math.floor(Math.min(max,limited?100:Infinity)*100+1e-8)/100,recommended=Math.min(maxAllowed,Math.max(0.1,Math.floor(needed*10)/10));
 const custom=p.desiredKwp!=null&&String(p.desiredKwp).trim()!=='';const kwp=custom?read(p,'desiredKwp'):recommended;
 if(custom&&(kwp>maxAllowed||Math.abs(kwp*100-Math.round(kwp*100))>1e-7))throw Error('Potenza desiderata non valida: massimo '+maxAllowed.toLocaleString('it-IT')+' kWp, incrementi di 0,01 kWp.');
 if(maxAllowed<0.1)throw Error('Superficie insufficiente: servono almeno '+(sqm*0.1).toLocaleString('it-IT')+' m² con la densità selezionata.');
 if(kwp<0.1)throw Error('La potenza desiderata deve essere almeno 0,1 kWp.');
 const production=kwp*yieldKwh;
 const demand=['f1','f2','f3'].map(k=>read(p,k));
 const fast=p.billMode==='fast';
 const rawDirect=fast?fastDirect(demand,production):weeklyDirect(demand,production,p.schedule);
 const rawSelf=rawDirect.reduce((a,b)=>a+b,0),directLimit=FCC_ASSUMPTIONS.directLimit;
 const directScale=rawSelf>0?Math.min(1,production*directLimit/rawSelf):0;
 const direct=rawDirect.map(v=>v*directScale);
 const self=direct.reduce((a,b)=>a+b,0),exported=production-self,grid=consumption-self;
 const {efficiency,cycles}=FCC_ASSUMPTIONS;
 const capacity=Math.floor(Math.min(exported/cycles,grid/(cycles*efficiency),kwp)*10)/10;
 const charged=Math.min(exported,capacity*cycles,grid/efficiency),delivered=charged*efficiency;
 const remaining=demand.map((v,i)=>Math.max(0,v-direct[i]));
 const bands=demand.map((consumption,i)=>{const without=direct[i],withBattery=without+(grid>0?delivered*remaining[i]/grid:0);return {band:'F'+(i+1),consumption,without,withBattery,gridWithout:Math.max(0,consumption-without),gridWith:Math.max(0,consumption-withBattery)};});
 return {fast,directLimit,rawSelf,prudenceApplied:directScale<1&&rawSelf>0,bands,consumption,sqm,needed,max,maxAllowed,recommended,custom,kwp,production,self,exported,grid,capacity,limited,capped,withStorage:{used:self+delivered,exported:exported-charged,grid:grid-delivered,loss:charged-delivered}};
}
export function commercialAnalysis(p,s,storage=false,preview=false){
 const bill=billAnalysis(p),a=FCC_ASSUMPTIONS,v=storage?s.withStorage:{used:s.self,exported:s.exported,grid:s.grid};
 const gseRate=p.gseRate==null?a.gseRate:read(p,'gseRate'),cerEffective=p.cerEffective==null?a.cerShare*a.cerRate:read(p,'cerEffective');
 const saving=v.used*bill.price,gse=v.exported*gseRate,cer=p.cer==='yes'?v.exported*cerEffective:0;
 const connectionPending=s.kwp>100&&(p.connectionCost==null||p.connectionCost===''),connectionCost=s.kwp>100&&!connectionPending?read(p,'connectionCost'):0;
 const grossBenefit=saving+gse+cer,maintenance=preview?0:read(p,'maintenance'),investment=preview?0:read(p,'plantCost')+(storage?s.capacity*read(p,'batteryCost'):0)+connectionCost;
 if(!preview&&investment<=0)throw Error('Inserire il prezzo dell’impianto.');
 const benefit=grossBenefit-maintenance;
 return {...v,saving,gse,cer,grossBenefit,maintenance,investment,connectionPending,connectionCost,benefit,range:[benefit*.85,benefit*1.15].sort((a,b)=>a-b)};
}
export function residualAmount(p,v){
 if(!['lease','rental'].includes(p.purchase))return 0;
 const percent=p.residual==null||p.residual===''?0:read(p,'residual');
 if(percent>100)throw Error('Riscatto: percentuale compresa tra 0 e 100.');
 return v.investment*percent/100;
}
function dllRate(p,v){if(!p.dllAmount||!['lease','rental'].includes(p.purchase))return undefined;if(v.connectionPending||Math.abs(v.investment-Number(p.dllPrice))>0.005||Math.abs(Number(p.desiredKwp)-Number(p.dllKwp))>0.001)return null;return read(p,'dllAmount')/(p.dllPeriod==='quarterly'?3:1);}
export function installmentAmount(p,v){
 const dll=dllRate(p,v);if(dll!==undefined)return dll;
 if(!p.purchase||p.purchase==='direct')return 0;
 if(v.connectionPending)return null;
 if(p.purchase==='rental')return p.rentalMonthly==null||p.rentalMonthly===''?null:read(p,'rentalMonthly');
 const key=p.purchase==='lease'?'leaseRate':'rate';
 if(p.months==null||p.months===''||p[key]==null||p[key]==='')return null;
 return payment(v.investment-read(p,'advance'),read(p,key),read(p,'months'),residualAmount(p,v));
}
export function financeAnalysis(p,v){
 const eur=n=>n.toLocaleString('it-IT',{style:'currency',currency:'EUR'}), rows=[];
 const dll=dllRate(p,v);if(dll!==undefined){if(dll===null)return [['Rata DLL','Non applicabile a questa configurazione; preventivo dedicato necessario']];const n=p.dllPeriod==='quarterly'?28:84;return [['Listino DLL',String(p.dllVersion)],['Configurazione DLL','AZ.'+p.dllKwp],['Assistenza da listino',p.dllAssistance==='1'?'Inclusa':'Non inclusa'],['Recupero fiscale indicato nel listino (da validare)',eur(read(p,'dllFiscalReference'))],['Rata contrattuale ('+n+' rate)',eur(read(p,'dllAmount'))+(n===28?'/trimestre':'/mese')],['Spese istruttoria e bolli',eur(read(p,'dllFee'))],['Totale rate e istruttoria (IVA esclusa)',eur(n*read(p,'dllAmount')+read(p,'dllFee'))],['Anticipo, riscatto e fiscalità','Da verificare su preventivo e con consulente']];}
 const fiscal=k=>p[k]===''||p[k]==null?null:read(p,k);
 const td=fiscal('taxDirect'),tf=fiscal('taxFinance'),tl=fiscal('taxLease');
 if(!p.purchase||p.purchase==='direct'){rows.push(['Beneficio fiscale annuo acquisto',td===null?'Da verificare':eur(td)]);if(td!==null)rows.push(['Saldo annuo acquisto con beneficio fiscale ipotizzato',eur(v.benefit+td)]);if(p.purchase==='direct')return rows;}
 if(p.months==null||p.months===''){rows.push(['Condizioni di acquisto','Da definire']);return rows;}
 const m=read(p,'months'),adv=read(p,'advance'),res=p.purchase?residualAmount(p,v):(p.residual==null?0:read(p,'residual'));
 if(p.purchase==='rental'){const monthly=installmentAmount(p,v);if(!Number.isInteger(m)||m<=0||adv>v.investment)throw Error('Durata o anticipo non validi.');if(monthly===null)return [['Noleggio operativo - condizioni','Da definire']];return [['Noleggio operativo - riscatto ipotizzato',eur(res)],['Noleggio operativo - esborso complessivo (anticipo, canoni, riscatto)',eur(adv+monthly*m+res)],['Noleggio operativo - beneficio fiscale annuo',fiscal('taxRental')===null?'Da verificare':eur(fiscal('taxRental'))]];}
 if(!Number.isInteger(m)||m<=0||adv>v.investment)throw Error('Durata o anticipo non validi.');
 for(const [label,key,residual,tax] of [['Finanziamento','rate',0,tf],['Leasing','leaseRate',res,tl]]){
 if(p.purchase&&p.purchase!==(key==='rate'?'finance':'lease'))continue;
 if(p[key]==null||p[key]===''){rows.push([label+' - condizioni','Da definire']);continue;}
 const monthly=payment(v.investment-adv,read(p,key),m,residual);
 if(key==='leaseRate')rows.push(['Leasing - importo riscatto',eur(residual)]);
 rows.push([label+' - esborso complessivo (anticipo, rate, riscatto)',eur(adv+monthly*m+residual)],[label+' - saldo medio mensile durante le rate (prima imposte, anticipo e riscatto esclusi)',eur(v.benefit/12-monthly)],[label+' - beneficio fiscale annuo',tax===null?'Da verificare':eur(tax)]);
 if(tax!==null)rows.push([label+' - saldo mensile con beneficio fiscale ipotizzato',eur((v.benefit+tax)/12-monthly)]);
 }
 return rows;
}

export function monthlyInstallment(p,v){
 if(!p.purchase||p.purchase==='direct')return 'Non prevista — acquisto diretto';
 if(v.connectionPending)return 'Da definire dopo preventivo connessione';
 const amount=installmentAmount(p,v);
 if(amount===null)return 'Da definire';
 return amount.toLocaleString('it-IT',{style:'currency',currency:'EUR'})+(p.dllAmount?(p.dllPeriod==='quarterly'?'/mese equivalente (listino DLL, rata trimestrale)':'/mese (listino DLL)'):'/mese (indicativa)');
}
