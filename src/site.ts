export const env = import.meta.env.PUBLIC_DEPLOY_ENV === 'production' ? 'production' as const : 'staging' as const;
export const site = {name:'Fotovoltaico Pro',owner:'Trasys S.r.l.',ownerAddress:'Via San Sisto 34, 24126 Bergamo (BG), Italia',email:'info@fotovoltaicopro.it',developer:{name:'Trasys S.r.l.',url:'https://trasys.it'},origin:'Italia',social:{}};
