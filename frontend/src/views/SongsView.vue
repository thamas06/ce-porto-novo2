<script setup>
import { ref } from 'vue'
import { Pencil, Plus, Presentation, Trash2 } from 'lucide-vue-next'
import { api, session, toForm, toLocal } from '../api'
import { useAction, useList } from '../useList'
import FileField from '../components/FileField.vue'
import Modal from '../components/Modal.vue'
import Pager from '../components/Pager.vue'

const admin = session.user.is_admin
const list = useList('songs', { manage: admin ? 1 : '', category: '' })
const action = useAction()
const form = ref(null)
const edit = (s) => { form.value = s ? { id: s.id, title: s.title, artist: s.artist ?? '', album: s.album ?? '', category: s.category, lyrics: s.lyrics ?? '', published_at: toLocal(s.published_at), current: s } : { title: '', artist: '', album: '', category: 'louange', lyrics: '', published_at: '' } }
async function save() {
  const { id, current, ...data } = form.value
  if (await action.run(() => api('POST', id ? `songs/${id}` : 'songs', toForm(data)), 'Chant enregistré.')) { form.value = null; list.load() }
}
const remove = (s) => confirm(`Supprimer « ${s.title} » ?`) && action.run(() => api('DELETE', `songs/${s.id}`)).then(list.load)
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center"><h1 class="h1 flex-1">Musique</h1><button v-if="admin" class="btn btn-primary" @click="edit()"><Plus class="size-4" /> Ajouter un chant</button></div>
    <div class="flex flex-wrap gap-2"><input v-model="list.filters.search" type="search" class="input sm:max-w-sm" placeholder="Titre, artiste ou paroles" aria-label="Rechercher" /><select v-model="list.filters.category" class="input w-auto" aria-label="Catégorie"><option value="">Toutes les catégories</option><option v-for="(l, k) in list.extra.categories" :key="k" :value="k">{{ l }}</option></select></div>
    <div class="card p-0 overflow-x-auto"><p v-if="!list.loading && !list.rows.length" class="empty">Aucun chant.</p>
      <table v-else class="table"><thead><tr><th>Chant</th><th>Catégorie</th><th>Audio</th><th>Écoutes</th><th></th></tr></thead><tbody><tr v-for="s in list.rows" :key="s.id"><td><p class="font-medium text-slate-900">{{ s.title }} <span v-if="s.scheduled" class="badge badge-blue">Programmé</span></p><p class="text-slate-500">{{ [s.artist, s.album].filter(Boolean).join(' · ') }}</p></td><td>{{ s.category_label }}</td><td><audio v-if="s.file" :src="s.file" controls preload="none" class="h-8 w-56" /><span v-else class="text-slate-500">Paroles seules</span></td><td>{{ s.plays }}</td><td class="text-right whitespace-nowrap"><a v-if="s.lyrics" :href="`/projection/${s.id}`" target="_blank" class="btn btn-sm"><Presentation class="size-4" /> Projeter</a><template v-if="admin"><button class="icon-btn" aria-label="Modifier" @click="edit(s)"><Pencil class="size-4" /></button><button class="icon-btn" aria-label="Supprimer" @click="remove(s)"><Trash2 class="size-4" /></button></template></td></tr></tbody></table><Pager :list="list" />
    </div>
    <Modal v-if="form" :title="form.id ? 'Modifier le chant' : 'Nouveau chant'" wide @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <div class="grid sm:grid-cols-2 gap-4"><label><span class="label">Titre *</span><input v-model="form.title" class="input" required /></label><label><span class="label">Artiste / chorale</span><input v-model="form.artist" class="input" /></label><label><span class="label">Album</span><input v-model="form.album" class="input" /></label><label><span class="label">Catégorie</span><select v-model="form.category" class="input"><option v-for="(l, k) in list.extra.categories" :key="k" :value="k">{{ l }}</option></select></label><FileField v-model="form.file" label="Fichier audio" accept="audio/*,.m4a" :current="form.current?.file" /><FileField v-model="form.cover" label="Pochette" accept="image/*" :current="form.current?.cover" /></div>
        <label class="block"><span class="label">Paroles</span><textarea v-model="form.lyrics" rows="10" class="input font-mono" placeholder="Premier couplet…&#10;&#10;Refrain…" /><span class="text-xs text-slate-500">Laissez une ligne vide entre les strophes : chacune devient une diapositive à la projection. Pour un défilement synchronisé, commencez chaque ligne par son moment, par exemple [00:15].</span></label>
        <label class="block sm:max-w-xs"><span class="label">Publier le (vide = maintenant)</span><input v-model="form.published_at" type="datetime-local" class="input" /></label>
        <div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">Annuler</button><button class="btn btn-primary" :disabled="action.busy">{{ action.busy ? 'Envoi en cours…' : 'Enregistrer' }}</button></div>
      </form>
    </Modal>
  </div>
</template>
