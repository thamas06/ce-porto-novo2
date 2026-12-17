<script setup>
import { ref } from 'vue'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { api, formatDate, formatDateTime, toForm, toLocal } from '../api'
import { useAction, useList } from '../useList'
import FileField from '../components/FileField.vue'
import Modal from '../components/Modal.vue'
import Pager from '../components/Pager.vue'

const list = useList('resources', { manage: 1, type: '' })
const action = useAction()
const form = ref(null)
const size = (n) => (n ? `${(n / 1048576).toFixed(1).replace('.', ',')} Mo` : '')
const edit = (r) => { form.value = r ? { id: r.id, type: r.type, title: r.title, author: r.author ?? '', theme: r.theme ?? '', date: r.date ?? '', description: r.description ?? '', body: r.body ?? '', published_at: toLocal(r.published_at), current: r } : { type: 'audio', title: '', author: '', theme: '', date: '', description: '', body: '', published_at: '' } }
async function save() {
  const { id, current, ...data } = form.value
  if (await action.run(() => api('POST', id ? `resources/${id}` : 'resources', toForm(data)), 'Ressource enregistrée.')) { form.value = null; list.load() }
}
const remove = (r) => confirm(`Supprimer « ${r.title} » et son fichier ?`) && action.run(() => api('DELETE', `resources/${r.id}`)).then(list.load)
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center"><h1 class="h1 flex-1">Bibliothèque</h1><button class="btn btn-primary" @click="edit()"><Plus class="size-4" /> Ajouter</button></div>
    <div class="flex flex-wrap gap-2"><input v-model="list.filters.search" type="search" class="input sm:max-w-sm" placeholder="Titre, auteur ou thème" aria-label="Rechercher" /><select v-model="list.filters.type" class="input w-auto" aria-label="Catégorie"><option value="">Toutes les catégories</option><option v-for="(l, k) in list.extra.types" :key="k" :value="k">{{ l }}</option></select></div>
    <div class="card p-0 overflow-x-auto"><p v-if="!list.loading && !list.rows.length" class="empty">Aucune ressource.</p>
      <table v-else class="table"><thead><tr><th>Titre</th><th>Catégorie</th><th>Date</th><th>Fichier</th><th>Ouvertures</th><th></th></tr></thead><tbody><tr v-for="r in list.rows" :key="r.id"><td><p class="font-medium text-slate-900">{{ r.title }} <span v-if="r.scheduled" class="badge badge-blue">Paraît le {{ formatDateTime(r.published_at) }}</span></p><p class="text-slate-500">{{ [r.author, r.theme].filter(Boolean).join(' · ') }}</p></td><td>{{ r.type_label }}</td><td>{{ formatDate(r.date) }}</td><td><a v-if="r.file" :href="r.file" target="_blank" class="text-brand-700 underline">Ouvrir</a> <span class="text-slate-500">{{ size(r.size) }}</span><span v-if="!r.file">Texte</span></td><td>{{ r.plays }}</td><td class="text-right whitespace-nowrap"><button class="icon-btn" aria-label="Modifier" @click="edit(r)"><Pencil class="size-4" /></button><button class="icon-btn" aria-label="Supprimer" @click="remove(r)"><Trash2 class="size-4" /></button></td></tr></tbody></table><Pager :list="list" />
    </div>
    <Modal v-if="form" :title="form.id ? 'Modifier la ressource' : 'Nouvelle ressource'" wide @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <div class="grid sm:grid-cols-2 gap-4"><label><span class="label">Catégorie</span><select v-model="form.type" class="input"><option v-for="(l, k) in list.extra.types" :key="k" :value="k">{{ l }}</option></select></label><label><span class="label">Titre *</span><input v-model="form.title" class="input" required /></label><label><span class="label">Auteur / prédicateur</span><input v-model="form.author" class="input" /></label><label><span class="label">Thème</span><input v-model="form.theme" class="input" /></label><label><span class="label">Date du message</span><input v-model="form.date" type="date" class="input" /></label><label><span class="label">Publier le (vide = maintenant)</span><input v-model="form.published_at" type="datetime-local" class="input" /></label></div>
        <label class="block"><span class="label">Description</span><textarea v-model="form.description" rows="2" class="input" /></label>
        <FileField v-model="form.file" :label="form.type === 'audio' ? 'Fichier audio' : 'Fichier'" :accept="form.type === 'audio' ? 'audio/*,.m4a' : '.pdf,.epub,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,audio/*'" :current="form.current?.file" :help="form.type === 'audio' ? 'MP3 à 64 kbit/s conseillé : une heure de message pèse environ 30 Mo.' : 'PDF conseillé : il se lit dans l\'application.'" />
        <label v-if="form.type !== 'audio'" class="block"><span class="label">Ou texte du message</span><textarea v-model="form.body" rows="8" class="input" /></label><FileField v-model="form.cover" label="Image de couverture" accept="image/*" :current="form.current?.cover" />
        <p class="text-xs text-slate-500">Publiez uniquement des contenus de l'église ou dont vous avez l'autorisation.</p>
        <div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">Annuler</button><button class="btn btn-primary" :disabled="action.busy">{{ action.busy ? 'Envoi en cours…' : 'Enregistrer' }}</button></div>
      </form>
    </Modal>
  </div>
</template>
