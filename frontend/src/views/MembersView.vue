<script setup>
import { onMounted, reactive, ref } from 'vue'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { api, download, formatDate, notify, query, session, toForm, today } from '../api'
import { useAction, useList } from '../useList'
import Avatar from '../components/Avatar.vue'
import FileField from '../components/FileField.vue'
import Modal from '../components/Modal.vue'
import Pager from '../components/Pager.vue'

const admin = session.user.is_admin
const list = useList('members', { profession: '', address: '', age_min: '', age_max: '', department_id: '', gender: '', status: '' })
const options = ref({ statuses: {}, genders: {}, marital: {}, departments: [] })
onMounted(() => api('GET', 'members/options').then((o) => { options.value = o }).catch((e) => notify(e.message, 'error')))

const action = useAction()
const more = ref(false)
const detail = ref(null)
const form = ref(null)
const photo = ref()
const fields = ['last_name', 'first_names', 'birth_date', 'gender', 'marital_status', 'profession', 'bio', 'phone', 'email', 'address', 'joined_at', 'baptized_at', 'status']

function edit(m) {
  photo.value = undefined
  detail.value = null
  form.value = reactive({ id: m?.id, photo: m?.photo, ...Object.fromEntries(fields.map((f) => [f, m?.[f] ?? ''])), status: m?.status ?? 'active', department_ids: m?.departments.map((d) => d.id) ?? [] })
}
async function save() {
  const { id, photo: _, ...data } = form.value
  const body = Object.fromEntries(Object.entries(data).map(([k, v]) => [k, v === '' ? null : v]))
  if (await action.run(async () => {
    const saved = await api(id ? 'PUT' : 'POST', id ? `members/${id}` : 'members', body)
    form.value.id = saved.id // en cas d'échec de la photo, on ne recrée pas la fiche
    if (photo.value) await api('POST', `members/${saved.id}/photo`, toForm({ photo: photo.value }))
  }, 'Fiche enregistrée.')) { form.value = null; list.load() }
}
const remove = (m) => confirm(`Supprimer la fiche${m.has_account ? ' et le compte' : ''} de ${m.name} ? C'est irréversible.`) && action.run(() => api('DELETE', `members/${m.id}`), 'Fiche supprimée.').then((ok) => { if (ok) { detail.value = null; list.load() } })
const exportAs = (format) => action.run(() => download(query(`members/export/${format}`, list.filters)))
const statusClass = { active: 'badge-green', inactive: '', away: 'badge-gold', transferred: 'badge-blue' }
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center gap-2">
      <h1 class="h1 flex-1">Membres</h1>
      <template v-if="admin"><button class="btn" :disabled="action.busy" @click="exportAs('xlsx')">Excel</button><button class="btn" :disabled="action.busy" @click="exportAs('pdf')">PDF</button><button class="btn btn-primary" @click="edit()"><Plus class="size-4" /> Ajouter un membre</button></template>
    </div>
    <div class="card space-y-3">
      <div class="flex gap-2"><input v-model="list.filters.search" type="search" class="input" placeholder="Rechercher par nom" aria-label="Rechercher par nom" /><button class="btn" :aria-expanded="more" @click="more = !more">Filtres</button></div>
      <div v-if="more" class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <input v-model="list.filters.profession" class="input" placeholder="Profession" aria-label="Profession" /><input v-model="list.filters.address" class="input" placeholder="Quartier" aria-label="Quartier" />
        <input v-model="list.filters.age_min" type="number" min="0" class="input" placeholder="Âge min." aria-label="Âge minimum" /><input v-model="list.filters.age_max" type="number" min="0" class="input" placeholder="Âge max." aria-label="Âge maximum" />
        <select v-model="list.filters.department_id" class="input" aria-label="Département"><option value="">Tous les départements</option><option v-for="d in options.departments" :key="d.id" :value="d.id">{{ d.name }}</option></select>
        <select v-model="list.filters.gender" class="input" aria-label="Sexe"><option value="">Hommes et femmes</option><option v-for="(l, k) in options.genders" :key="k" :value="k">{{ l }}</option></select>
        <select v-model="list.filters.status" class="input" aria-label="Statut"><option value="">Tous les statuts</option><option v-for="(l, k) in options.statuses" :key="k" :value="k">{{ l }}</option></select>
      </div>
    </div>
    <div class="card p-0 overflow-x-auto">
      <p v-if="!list.loading && !list.rows.length" class="empty">Aucun membre trouvé.</p>
      <table v-else class="table">
        <thead><tr><th>Nom</th><th>Âge</th><th>Téléphone</th><th>Profession</th><th>Départements</th><th>Statut</th></tr></thead>
        <tbody>
          <tr v-for="m in list.rows" :key="m.id" class="hover:bg-slate-50">
            <td><button class="flex items-center gap-3 text-left font-medium text-slate-900 hover:underline" @click="detail = m"><Avatar :src="m.photo" :name="m.name" /> {{ m.name }}</button></td>
            <td>{{ m.age ?? '—' }}</td><td class="whitespace-nowrap">{{ m.phone ?? 'Masqué' }}</td><td>{{ m.profession ?? '—' }}</td><td>{{ m.departments.map((d) => d.name).join(', ') || '—' }}</td><td><span :class="['badge', statusClass[m.status]]">{{ m.status_label }}</span></td>
          </tr>
        </tbody>
      </table>
      <Pager :list="list" />
    </div>

    <Modal v-if="detail" :title="detail.name" @close="detail = null">
      <div class="flex items-center gap-4 mb-5"><Avatar :src="detail.photo" :name="detail.name" size="size-20 text-xl" /><div><span :class="['badge', statusClass[detail.status]]">{{ detail.status_label }}</span><p v-if="detail.bio" class="text-sm text-slate-600 mt-2">{{ detail.bio }}</p></div></div>
      <dl class="grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
        <template v-for="[k, v] in [['Âge', detail.age && `${detail.age} ans`], ['Date de naissance', detail.birth_date && formatDate(detail.birth_date)], ['Sexe', detail.gender_label], ['Situation', detail.marital_label], ['Profession', detail.profession], ['Téléphone', detail.phone], ['E-mail', detail.email], ['Quartier', detail.address], ['Adhésion', detail.joined_at && formatDate(detail.joined_at)], ['Baptême', detail.baptized_at && formatDate(detail.baptized_at)], ['Départements', detail.departments.map((d) => d.name).join(', ')]]" :key="k"><dt class="text-slate-500">{{ k }}</dt><dd>{{ v || '—' }}</dd></template>
      </dl>
      <div v-if="admin" class="flex justify-end gap-2 mt-6"><button class="btn text-red-700" :disabled="action.busy" @click="remove(detail)"><Trash2 class="size-4" /> Supprimer</button><button class="btn btn-primary" @click="edit(detail)"><Pencil class="size-4" /> Modifier</button></div>
    </Modal>

    <Modal v-if="form" :title="form.id ? 'Modifier la fiche' : 'Nouveau membre'" wide @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <FileField v-model="photo" label="Photo" accept="image/*" :current="form.photo" />
        <div class="grid sm:grid-cols-2 gap-4">
          <label><span class="label">Nom *</span><input v-model="form.last_name" class="input" required /></label><label><span class="label">Prénom(s) *</span><input v-model="form.first_names" class="input" required /></label>
          <label><span class="label">Date de naissance *</span><input v-model="form.birth_date" type="date" :max="today()" class="input" required /></label>
          <label><span class="label">Sexe *</span><select v-model="form.gender" class="input" required><option v-for="(l, k) in options.genders" :key="k" :value="k">{{ l }}</option></select></label>
          <label><span class="label">Téléphone / WhatsApp *</span><input v-model="form.phone" type="tel" class="input" required placeholder="01 97 00 00 00" /></label><label><span class="label">E-mail</span><input v-model="form.email" type="email" class="input" /></label>
          <label><span class="label">Profession *</span><input v-model="form.profession" class="input" required /></label><label><span class="label">Adresse / quartier</span><input v-model="form.address" class="input" /></label>
          <label><span class="label">Situation matrimoniale</span><select v-model="form.marital_status" class="input"><option value="">Non précisée</option><option v-for="(l, k) in options.marital" :key="k" :value="k">{{ l }}</option></select></label>
          <label><span class="label">Statut *</span><select v-model="form.status" class="input" required><option v-for="(l, k) in options.statuses" :key="k" :value="k">{{ l }}</option></select></label>
          <label><span class="label">Date d'adhésion</span><input v-model="form.joined_at" type="date" :max="today()" class="input" /></label><label><span class="label">Date de baptême</span><input v-model="form.baptized_at" type="date" :max="today()" class="input" /></label>
        </div>
        <label class="block"><span class="label">Présentation ({{ form.bio?.length ?? 0 }}/300)</span><textarea v-model="form.bio" maxlength="300" rows="2" class="input" /></label>
        <fieldset><legend class="label">Départements</legend><label v-for="d in options.departments" :key="d.id" class="inline-flex items-center gap-2 text-sm mr-4 mb-1"><input v-model="form.department_ids" type="checkbox" :value="d.id" /> {{ d.name }}</label></fieldset>
        <p v-if="!form.id" class="text-xs text-slate-500">Demandez l'accord de la personne avant d'enregistrer ses informations. Sans compte, sa fiche n'est visible que des responsables.</p>
        <div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">Annuler</button><button class="btn btn-primary" :disabled="action.busy">Enregistrer</button></div>
      </form>
    </Modal>
  </div>
</template>
