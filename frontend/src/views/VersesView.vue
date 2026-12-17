<script setup>
import { ref } from 'vue'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { api, formatLong, toForm, today } from '../api'
import { useAction, useList } from '../useList'
import FileField from '../components/FileField.vue'
import Modal from '../components/Modal.vue'
import Pager from '../components/Pager.vue'

const list = useList('verses', { manage: 1 })
const action = useAction()
const form = ref(null)
function nextDate() {
  const taken = new Set(list.rows.map((v) => v.date))
  const d = new Date(`${today()}T12:00:00Z`)
  while (taken.has(d.toISOString().slice(0, 10))) d.setUTCDate(d.getUTCDate() + 1)
  return d.toISOString().slice(0, 10)
}
const edit = (v) => { form.value = v ? { id: v.id, date: v.date, text: v.text, reference: v.reference, version: v.version, commentary: v.commentary ?? '', current: v.commentary_audio, remove_audio: false } : { date: nextDate(), text: '', reference: '', version: 'Louis Segond 1910', commentary: '' } }
async function save() {
  const { id, current, ...data } = form.value
  if (await action.run(() => api('POST', id ? `verses/${id}` : 'verses', toForm(data)), 'Verset enregistré.')) { form.value = null; list.load() }
}
const remove = (v) => confirm(`Supprimer le verset du ${formatLong(v.date)} ?`) && action.run(() => api('DELETE', `verses/${v.id}`)).then(list.load)
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center gap-3"><div class="flex-1"><h1 class="h1">Verset du jour</h1><p class="text-sm text-slate-500">Préparez plusieurs jours à l'avance : chaque verset paraît à sa date.</p></div><button class="btn btn-primary" @click="edit()"><Plus class="size-4" /> Ajouter</button></div>
    <input v-model="list.filters.search" type="search" class="input sm:max-w-sm" placeholder="Rechercher un mot ou une référence" aria-label="Rechercher" />
    <div class="space-y-3"><p v-if="!list.loading && !list.rows.length" class="card empty">Aucun verset.</p>
      <article v-for="v in list.rows" :key="v.id" class="card flex gap-4"><div class="flex-1"><p class="text-sm text-slate-500 first-letter:uppercase">{{ formatLong(v.date) }} <span v-if="v.scheduled" class="badge badge-blue">Programmé</span><span v-else-if="v.date === today()" class="badge badge-green">Aujourd'hui</span></p><p class="font-serif text-lg text-slate-900 my-1">« {{ v.text }} »</p><p class="text-sm font-medium text-brand-700">{{ v.reference }} ({{ v.version }})</p><p v-if="v.commentary" class="text-sm text-slate-600 mt-2 line-clamp-2">{{ v.commentary }}</p><p class="text-xs text-slate-500 mt-2">{{ v.reactions.amen }} amen · {{ v.reactions.like }} j'aime<template v-if="v.commentary_audio"> · commentaire audio</template></p></div><div class="whitespace-nowrap"><button class="icon-btn" aria-label="Modifier" @click="edit(v)"><Pencil class="size-4" /></button><button class="icon-btn" aria-label="Supprimer" @click="remove(v)"><Trash2 class="size-4" /></button></div></article>
      <Pager :list="list" />
    </div>
    <Modal v-if="form" :title="form.id ? 'Modifier le verset' : 'Nouveau verset'" wide @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <div class="grid sm:grid-cols-3 gap-4"><label><span class="label">Date *</span><input v-model="form.date" type="date" class="input" required /></label><label><span class="label">Référence *</span><input v-model="form.reference" class="input" required placeholder="Jean 3:16" /></label><label><span class="label">Version *</span><input v-model="form.version" class="input" required /></label></div>
        <label class="block"><span class="label">Texte du verset *</span><textarea v-model="form.text" rows="3" class="input" required /></label><label class="block"><span class="label">Commentaire du pasteur</span><textarea v-model="form.commentary" rows="6" class="input" /></label>
        <FileField v-model="form.audio" label="Commentaire audio" accept="audio/*,.m4a" :current="form.current" /><label v-if="form.current" class="flex gap-2 text-sm"><input v-model="form.remove_audio" type="checkbox" /> Retirer l'audio actuel</label>
        <div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">Annuler</button><button class="btn btn-primary" :disabled="action.busy">Enregistrer</button></div>
      </form>
    </Modal>
  </div>
</template>
