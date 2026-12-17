<script setup>
import { onMounted, ref, watch } from 'vue'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { api, notify, query } from '../api'
import { useAction } from '../useList'
import Modal from '../components/Modal.vue'

const rows = ref([])
const form = ref(null)
const search = ref('')
const found = ref([])
const action = useAction()
const load = () => api('GET', 'departments').then((r) => { rows.value = r }).catch((e) => notify(e.message, 'error'))
onMounted(load)
let timer
watch(search, (s) => { clearTimeout(timer); if (s.length < 2) { found.value = []; return } timer = setTimeout(async () => { found.value = (await api('GET', query('members', { search: s, per_page: 8 }))).data }, 250) })
function edit(d) { search.value = ''; form.value = d ? { id: d.id, name: d.name, description: d.description ?? '', leader_id: d.leader_id, leader: d.leader } : { name: '', description: '', leader_id: null } }
const save = () => action.run(async () => { const { id, leader, ...data } = form.value; rows.value = await api(id ? 'PUT' : 'POST', id ? `departments/${id}` : 'departments', data) }, 'Département enregistré.').then((ok) => { if (ok) form.value = null })
const remove = (d) => confirm(`Supprimer « ${d.name} » ? Ses annonces seront aussi supprimées. Les membres sont conservés.`) && action.run(() => api('DELETE', `departments/${d.id}`)).then(load)
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center"><h1 class="h1 flex-1">Départements</h1><button class="btn btn-primary" @click="edit()"><Plus class="size-4" /> Ajouter</button></div>
    <div class="card p-0 overflow-x-auto"><p v-if="!rows.length" class="empty">Aucun département.</p>
      <table v-else class="table"><thead><tr><th>Nom</th><th>Responsable</th><th>Membres</th><th></th></tr></thead><tbody><tr v-for="d in rows" :key="d.id"><td><p class="font-medium text-slate-900">{{ d.name }}</p><p class="text-slate-500">{{ d.description }}</p></td><td>{{ d.leader ?? '—' }}</td><td>{{ d.members_count }}</td><td class="text-right whitespace-nowrap"><button class="icon-btn" :aria-label="`Modifier ${d.name}`" @click="edit(d)"><Pencil class="size-4" /></button><button class="icon-btn" :aria-label="`Supprimer ${d.name}`" @click="remove(d)"><Trash2 class="size-4" /></button></td></tr></tbody></table>
    </div>
    <Modal v-if="form" :title="form.id ? 'Modifier le département' : 'Nouveau département'" @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <label class="block"><span class="label">Nom *</span><input v-model="form.name" class="input" required /></label><label class="block"><span class="label">Description</span><input v-model="form.description" class="input" /></label>
        <div><span class="label">Responsable</span>
          <p v-if="form.leader_id" class="flex items-center gap-2 text-sm">{{ form.leader }} <button type="button" class="btn btn-sm" @click="form.leader_id = null">Changer</button></p>
          <template v-else><input v-model="search" class="input" placeholder="Chercher un membre" aria-label="Chercher un responsable" /><ul class="text-sm"><li v-for="m in found" :key="m.id"><button type="button" class="w-full text-left px-3 py-2 hover:bg-slate-50" @click="Object.assign(form, { leader_id: m.id, leader: m.name })">{{ m.name }}</button></li></ul></template>
          <p class="text-xs text-slate-500 mt-1">Pour publier, cette personne doit aussi avoir le rôle « Leader » dans Inscriptions et comptes.</p>
        </div>
        <button class="btn btn-primary w-full" :disabled="action.busy">Enregistrer</button>
      </form>
    </Modal>
  </div>
</template>
