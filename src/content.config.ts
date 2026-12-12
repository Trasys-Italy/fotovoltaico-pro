import { defineCollection } from 'astro:content';
import { tpsSource } from '@edomea/tps-theme/lib/content-source';
import { blogSchema,pageSchema,translationSchema,translatedExtras,tpsType } from '@edomea/tps-theme/contract';
export const collections={
 blog:defineCollection({loader:tpsSource('blog'),schema:tpsType('blog',blogSchema,{label:'Post',titleField:'title',translatable:['title','description','social','blocks']})}),
 pages:defineCollection({loader:tpsSource('pages'),schema:tpsType('pages',pageSchema,{label:'Pagine',titleField:'title',translatable:['title','description','h1','blocks']})}),
 translations:defineCollection({loader:tpsSource('translations'),schema:translationSchema(['blog','pages'],[],{social:blogSchema.shape.social,...translatedExtras})})
};
