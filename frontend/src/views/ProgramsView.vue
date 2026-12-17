<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { ChevronLeft, ChevronRight, Plus } from 'lucide-vue-next'
import { api, formatLong, formatTime, notify, session, toForm, toLocal, today } from '../api'
import { useAction } from '../useList'
import FileField from '../components/FileField.vue'
import Modal from '../components/Modal.vue'

const admin = session.user.is_admin
const action = useAction()
const month = ref(today().slice(0, 7))
const data = ref({ data: [], types: {}, recurrences: {} })
const departments = ref([])
const form = ref(null)
const selected = ref(null)

async function load() {
  const [y, m] = month.value.split('-').map(Number)
  try { data.value = await api('GET', `programs?from=${month.value}-01&to=${month.value}-${new Date(y, m, 0).getDate()}`) } catch (e) { notify(e.message, 'error') }
}
watch(month, load, { immediate: true })
onMounted(() => api('GET', 'my-departments').then((d) => { departments.value = d }).catch(() => {}))
function move(n) { const [y, m] = month.value.split('-').map(Number); const d = new Date(y, m - 1 + n, 1); month.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}` }

const title = computed(() => new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(new Date(`${month.value}-15`)))
const cells = computed(() => {
  const [y, m] = month.value.split('-').map(Number)
  const offset = (new Date(y, m - 1, 1).getDay() + 6) % 7
  return [...Array(offset).fill(null), ...Array.from({ length: new Date(y, m, 0).getDate() }, (_, i) => {
    const date = `${month.value}-${String(i + 1).padStart(2, '0')}`
    return { day: i + 1, date, items: data.value.data.filter((p) => toLocal(p.starts_at).slice(0, 10) === date) }
  })]
})
const mine = (p) => admin || departments.value.some((d) => d.id === p.department_id)

function edit(p, date) {
  selected.value = null
  form.value = p
    ? { id: p.id, title: p.title, type: p.type, starts_at: p.first_starts_at, ends_at: p.first_ends_at ?? '', location: p.location ?? '', description: p.description ?? '', department_id: p.department_id ?? '', recurrence: p.recurrence, recurrence_until: p.recurrence_until ?? '', reminder_minutes: p.reminder_minutes ?? '', current: p.poster }
    : { title: '', type: 'culte', starts_at: `${date ?? today()}T09:00`, ends_at: '', location: '', description: '', department_id: admin ? '' : departments.value[0]?.id, recurrence: 'none', recurrence_until: '', reminder_minutes: 60 }
}
async function save() {
  const { id, current, ...body } = form.value
  if (body.recurrence === 'none') body.recurrence_until = ''
  if (await action.run(() => api('POST', id ? `programs/${id}` : 'programs', toForm(body)), 'Programme enregistré.')) { form.value = null; load() }
}
async function remove(p, once) {
  if (!confirm(once ? `Annuler « ${p.title} » le ${formatLong(p.starts_at)} seulement ?` : `Supprimer « ${p.title} »${p.recurrence !== 'none' ? ' et toutes ses répétitions' : ''} ?`)) return
  if (await action.run(() => api('DELETE', `programs/${p.id}${once ? `?date=${toLocal(p.starts_at).slice(0, 10)}` : ''}`))) { selected.value = null; load() }
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center gap-2"><h1 class="h1 flex-1">Programmes</h1><button class="icon-btn" aria-label="Mois précédent" @click="move(-1)"><ChevronLeft class="size-5" /></button><span class="w-40 text-center font-medium first-letter:uppercase">{{ title }}</span><button class="icon-btn" aria-label="Mois suivant" @click="move(1)"><ChevronRight class="size-5" /></button><button class="btn btn-primary" :disabled="!admin && !departments.length" @click="edit()"><Plus class="size-4" /> Ajouter</button></div>
    <div class="card p-0 overflow-x-auto"><div class="grid grid-cols-7 min-w-[42rem]">
      <div v-for="d in ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim']" :key="d" class="px-2 py-2 text-xs font-semibold text-slate-500 border-b border-slate-200">{{ d }}</div>
      <div v-for="(c, i) in cells" :key="i" class="min-h-24 border-b border-r border-slate-100 p-1.5 text-xs">
        <template v-if="c"><span :class="['inline-flex size-6 items-center justify-center rounded-full', c.date === today() && 'bg-brand-700 text-white font-bold']">{{ c.day }}</span>
          <button v-for="p in c.items" :key="`${p.id}${p.starts_at}`" class="block w-full text-left rounded bg-brand-50 text-brand-700 px-1.5 py-1 mt-1 hover:bg-brand-100" @click="selected = p"><span class="font-semibold">{{ formatTime(p.starts_at) }}</span> {{ p.title }}</button></template>
      </div>
    </div></div>

    <Modal v-if="selected" :title="selected.title" @close="selected = null">
      <img v-if="selected.poster" :src="selected.poster" alt="Affiche" class="rounded-lg mb-4 max-h-72 mx-auto" />
      <div class="text-sm space-y-1"><p><span class="badge badge-blue">{{ selected.type_label }}</span> {{ selected.recurrence !== 'none' ? selected.recurrence_label : '' }}</p><p class="first-letter:uppercase font-medium">{{ formatLong(selected.starts_at) }}, {{ formatTime(selected.starts_at) }}<template v-if="selected.ends_at"> – {{ formatTime(selected.ends_at) }}</template></p><p>{{ selected.location }}</p><p v-if="selected.department">Département : {{ selected.department }}</p><p class="whitespace-pre-line text-slate-600">{{ selected.description }}</p></div>
      <div v-if="mine(selected)" class="flex flex-wrap justify-end gap-2 mt-6"><button v-if="selected.recurrence !== 'none'" class="btn" @click="remove(selected, true)">Annuler cette date</button><button class="btn text-red-700" @click="remove(selected)">Supprimer</button><button class="btn btn-primary" @click="edit(selected)">Modifier</button></div>
    </Modal>
    <Modal v-if="form" :title="form.id ? 'Modifier le programme' : 'Nouveau programme'" wide @close="form = null">
      <form class="space-y-4" @submit.prevent="save">
        <label class="block"><span class="label">Titre *</span><input v-model="form.title" class="input" required /></label>
        <div class="grid sm:grid-cols-2 gap-4">
          <label><span class="label">Type</span><select v-model="form.type" class="input"><option v-for="(l, k) in data.types" :key="k" :value="k">{{ l }}</option></select></label>
          <label><span class="label">Département</span><select v-model="form.department_id" class="input" :required="!admin"><option v-if="admin" value="">Toute l'église</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
          <label><span class="label">Début *</span><input v-model="form.starts_at" type="datetime-local" class="input" required /></label><label><span class="label">Fin</span><input v-model="form.ends_at" type="datetime-local" :min="form.starts_at" class="input" /></label>
          <label><span class="label">Répétition</span><select v-model="form.recurrence" class="input"><option v-for="(l, k) in data.recurrences" :key="k" :value="k">{{ l }}</option></select></label><label v-if="form.recurrence !== 'none'"><span class="label">Jusqu'au (vide = sans fin)</span><input v-model="form.recurrence_until" type="date" class="input" /></label>
          <label><span class="label">Lieu</span><input v-model="form.location" class="input" /></label><label><span class="label">Rappel</span><select v-model="form.reminder_minutes" class="input"><option value="">Aucun</option><option :value="30">30 minutes avant</option><option :value="60">1 heure avant</option><option :value="180">3 heures avant</option><option :value="1440">La veille</option><option :value="10080">Une semaine avant</option></select></label>
        </div>
        <label class="block"><span class="label">Description</span><textarea v-model="form.description" rows="3" class="input" /></label><FileField v-model="form.poster" label="Affiche" accept="image/*" :current="form.current" />
        <p v-if="form.id && form.recurrence !== 'none'" class="text-xs text-slate-500">La modification s'applique à toutes les dates de ce programme.</p>
        <div class="flex justify-end gap-2"><button type="button" class="btn" @click="form = null">Annuler</button><button class="btn btn-primary" :disabled="action.busy">Enregistrer</button></div>
      </form>
    </Modal>
  </div>
</template>
