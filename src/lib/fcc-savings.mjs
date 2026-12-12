import {billAnalysis} from './fcc.mjs';
export function savingsAnalysis(p,s,storage=false){
 const bill=billAnalysis(p),v=storage?s.withStorage:{used:s.self,exported:s.exported,grid:s.grid};
 const n=(key)=>{const x=p[key];if(x==null||String(x).trim()===''||!Number.isFinite(Number(x))||Number(x)<0)throw Error('Dato non valido: '+key);return Number(x);};
 const saving=v.used*bill.price,gse=v.exported*n('gseRate'),cer=p.cer==='yes'?v.exported*n('cerEffective'):0;
 return {...v,saving,gse,cer,grossBenefit:saving+gse+cer};
}
