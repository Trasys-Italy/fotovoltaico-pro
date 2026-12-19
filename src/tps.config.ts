import './styles/lead-capture.css';
import { defineTheme } from '@edomea/tps-theme/config';
import { site, env } from './site';
export default defineTheme<'it'>({site,env,brand:{logo:'/brand/fvp-logo.svg',logoHeader:{width:260,height:50},logoFooter:{width:260,height:50},ogImage:'/foto/impianto-industriale.webp',themeColor:'#397564',photoFallback:'/favicon.svg'},nav:()=>[['/#guida','Le guide'],['/#imprese','Per le imprese'],['/blog/','Blog'],['/configuratore/','Calcola risparmio'],['/seguici/','Seguici'],['/fcc/index.php','Area riservata'],['/richiedi-consulenza/?origine=topbar','Richiedi una consulenza']],footerLinks:()=>[[{href:'/blog/',label:'Blog'},{href:'/configuratore/',label:'Calcola risparmio'},{href:'/seguici/',label:'Seguici sui social'},{href:'/fcc/index.php',label:'Area di calcolo riservata'}],[{href:'/#privacy',label:'Privacy e cookie'}]],cookieScript:'/tps-avviso.js'});

// Release 2026-12-19: menu Blog label.
