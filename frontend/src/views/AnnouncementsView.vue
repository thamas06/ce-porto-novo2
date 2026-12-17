<script setup>
import { onMounted, ref } from 'vue'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { api, formatDateTime, notify, session, toForm, toLocal } from '../api'
import { useAction, useList } from '../useList'
import FileField from '../components/FileField.vue'
import Modal from '../components/Modal.vue'
import Pager from '../components/Pager.vue'

const admin = session.user.is_admin
const list = useList('announcements', { manage: 1 })
const departments = ref([])
onMounted(() => api('GET', 'my-departments').then((d) => { departments.value = d }).catch((e) => notify(e.message, 'error')))
const action = useAction()
const form = ref(null)
const levels = { normal: '', important: 'badge-gold', urgent: 'badge-red' }
const states = { scheduled: ['Programmée', 'badge-blue'], published: ['En ligne', 'badge-green'], expired: ['Expirée', ''] }

const edit = (a) => {
  form.value = a
    ? { id: a.id, title: a.title, content: a.content, level: a.level, target: a.target, department_id: a.department_id ?? '', is_public: a.is_public, published_at: toLocal(a.published_at), expires_at: toLocal(a.expires_at), current: a }
    : { title: '', content: '', level: 'normal', target: admin ? 'all' : 'department', department_id: departments.value[0]?.id ?? '', is_public: false, published_at: '', expires_at: '' }
}
async function save() {
  const { id, current, ...data } = form.value
  if (data.target !== 'department') data.department_id = ''
  if (await action.run(() => api('POST', id ? `announcements/${id}` : 'announcements', toForm(data)), 'Annonce enregistrée.')) { form.value = null; list.load() }
}
const remove = (a) => confirm(`Supprimer « ${a.title} » ?`) && action.run(() => api('DELETE', `announcements/${a.id}`)).then(list.load)
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center gap-3"><h1 class="h1 flex-1">Annonces</h1><button class="btn btn-primary" :disabled="!admin && !departments.length" @click="edit()"><Plus class="size-4" /> Nouvelle annonce</button></div>
    <p v-if="!admin && !departments.length" class="card text-sm">Vous n'êtes responsable d'aucun département pour l'instant. Demandez au secrétariat de vous désigner.</p>
    <input v-model="list.filters.search" type="search" class="input sm:max-w-sm" placeholder="Rechercher" aria-label="Rechercher" />
    <div class="card p-0 overflow-x-auto"><p v-if="!list.loading && !list.rows.length" class="empty">Aucune annonce.</p>
      <table v-else class="table"><thead><tr><th>Annonce</th><th>Pour</th><th>Publication</th><th>Lectures</th><th></th></tr></thead><tbody>
        <tr v-for="a in list.rows" :key="a.id"><td><p class="font-medium text-slate-900">{{ a.title }} <span v-if="a.level !== 'normal'" :class="['badge', levels[a.level]]">{{ a.level_label }}</span></p><p class="text-slate-500 line-clamp-1">{{ a.content }}</p></td><td>{{ a.target_label }}<span v-if="a.is_public" class="badge ml-1">+ invités</span></td><td><span :class="['badge', states[a.state][1]]">{{ states[a.state][0] }}</span><p class="text-xs text-slate-500 mt-1">{{ formatDateTime(a.published_at) }}</p></td><td>{{ a.views }}</td><td class="text-right whitespace-nowrap"><button class="icon-btn" :aria-label="`Modifier ${a.title}`" @click="edit(a)"><Pencil class="size-4" /></button><button class="icon-btn" :aria-label="`Supprimer ${a.title}`" @click="remove(a)"><Trash2 class="size-4" /></button></td></tr>
      </tbody></table><Pager :list="list" />
    </div>
    <Modal v-if="form" :title="form.id ? 'Modifier l\'annonce' : 'Nouvelle annonce'" wide @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <label class="block"><span class="label">Titre *</span><input v-model="form.title" class="input" required maxlength="200" /></label>
        <label class="block"><span class="label">Contenu *</span><textarea v-model="form.content" class="input" rows="6" required /></label>
        <div class="grid sm:grid-cols-2 gap-4">
          <label><span class="label">Importance</span><select v-model="form.level" class="input"><option v-for="(l, k) in list.extra.levels" :key="k" :value="k">{{ l }}</option></select></label>
          <label v-if="admin"><span class="label">Destinataires</span><select v-model="form.target" class="input"><option v-for="(l, k) in list.extra.targets" :key="k" :value="k">{{ l }}</option></select></label>
          <label v-if="form.target === 'department'"><span class="label">Département *</span><select v-model="form.department_id" class="input" required><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
          <label><span class="label">Publier le (vide = maintenant)</span><input v-model="form.published_at" type="datetime-local" class="input" /></label><label><span class="label">Retirer le</span><input v-model="form.expires_at" type="datetime-local" class="input" /></label>
          <FileField v-model="form.image" label="Image" accept="image/*" :current="form.current?.image" /><FileField v-model="form.attachment" label="Pièce jointe" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt" :current="form.current?.attachment" help="20 Mo maximum" />
        </div>
        <label v-if="form.target === 'all'" class="flex items-center gap-2 text-sm"><input v-model="form.is_public" type="checkbox" /> Visible aussi des invités (personnes non validées)</label>
        <p class="text-xs text-slate-500">Les destinataires reçoivent une notification au moment de la publication. « Urgent » est épinglé en haut de l'accueil.</p>
        <div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">Annuler</button><button class="btn btn-primary" :disabled="action.busy">Enregistrer</button></div>
      </form>
    </Modal>
  </div>
</template>
