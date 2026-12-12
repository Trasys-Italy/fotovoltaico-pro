import { createI18n } from '@edomea/tps-theme/i18n';
import it from './locales/it.json';
export type Lang='it';
export type RouteKey='home'|'blog'|'post'|'page'|'newsletter'|'privacy'|'credits';
export const i18n=createI18n<Lang,RouteKey,typeof it>({defaultLang:'it',locales:{it:{label:'Italiano',intl:'it-IT'}},segments:{it:{home:'',blog:'blog',post:'blog/:p',page:':p',newsletter:'newsletter',privacy:'privacy',credits:'crediti-foto'}},dictionaries:{it}});
export const {LANGS,DEFAULT_LANG,href,routePath,alternates,dict,fmt}=i18n;
