// Ultimi contenuti pubblicati sui canali social di Fotovoltaico Pro.
// Unico punto da aggiornare quando esce un nuovo post o reel:
// aggiungere una voce in testa all'elenco (dal più recente).
// Ogni contenuto compare una sola volta, anche se pubblicato su più
// social: i link per piattaforma stanno in `links`.
// In futuro questo elenco potrà essere alimentato dalla dashboard SMM.
export interface SocialPost {
  title: string;
  date: string; // ISO, data di pubblicazione
  kind: 'Reel' | 'Carosello';
  links: {
    instagram?: string;
    facebook?: string;
  };
  cover: string;
  coverAlt: string;
  excerpt: string;
}

export const socialProfiles = [
  { platform: 'Instagram', handle: '@fotovoltaicopro.it', url: 'https://www.instagram.com/fotovoltaicopro.it/' },
  { platform: 'Facebook', handle: 'Fotovoltaico Pro', url: 'https://www.facebook.com/FotovoltaicoPRO.it/' },
] as const;

export const socialPosts: SocialPost[] = [
  {
    title: 'Le 5 domande prima di un preventivo',
    date: '2026-12-16',
    kind: 'Carosello',
    links: {
      instagram: 'https://www.instagram.com/p/DhBdYk9joMG/',
      facebook: 'https://facebook.com/61597328375241/posts/pfbid0gV3NzJ2KKHbRvA17cnB6sAvev5o4bzZFtYztowCESZJ5kUajKYhYmBQ3qDrbdaTyl/',
    },
    cover: '/foto/dimensionamento.webp',
    coverAlt: 'Valutazione della superficie utile per un impianto fotovoltaico aziendale',
    excerpt: 'Consumi annui, profilo orario, superficie, obiettivo e tempistica: le cinque risposte da avere prima di chiedere un preventivo.',
  },
  {
    title: 'Fotovoltaico aziendale: prima capisci, poi scegli',
    date: '2026-12-13',
    kind: 'Reel',
    links: {
      instagram: 'https://www.instagram.com/reel/Dg4nZIfvMX1/',
      facebook: 'https://facebook.com/reel/2558673854626521/',
    },
    cover: '/foto/impianto-industriale.webp',
    coverAlt: 'Impianto fotovoltaico su copertura industriale',
    excerpt: 'Il reel di presentazione: costi e benefici in base ai tuoi consumi, prima di decidere.',
  },
  {
    title: 'Nasce Fotovoltaico Pro',
    date: '2026-12-13',
    kind: 'Carosello',
    links: {
      instagram: 'https://www.instagram.com/p/Dg4d4uwD4-T/',
      facebook: 'https://facebook.com/61597328375241/posts/pfbid025KYKLYXh4Yks9YjE2aBXm7UeWAKUEsT4eSeTFDM4yoMPeGcKu1n6kgyCE9Mfpigbl/',
    },
    cover: '/foto/moduli-fotovoltaici.webp',
    coverAlt: 'Moduli fotovoltaici su copertura aziendale',
    excerpt: 'Il portale B2B dedicato al fotovoltaico per le imprese: prima i numeri e le ipotesi, poi gli operatori selezionati.',
  },
];

// Release 2026-12-19: Seguici card uniche e icone social.
