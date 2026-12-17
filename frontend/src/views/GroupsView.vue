<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { Pin, Send, Trash2 } from 'lucide-vue-next'
import { api, formatDate, formatDateTime, notify, query, session } from '../api'
import { useAction } from '../useList'
import Avatar from '../components/Avatar.vue'
import Modal from '../components/Modal.vue'

const action = useAction()
const groups = ref([])
const current = ref(null)
const tab = ref('messages')
const messages = ref([])
const people = ref([])
const reports = ref([])
const text = ref('')
const rules = ref(null)
const sanction = ref(null)
const invite = ref(null)
const canModerate = computed(() => groups.value.some((g) => g.is_moderator))
const group = computed(() => groups.value.find((g) => g.id === current.value))
const statuses = { active: ['Membre', ''], requested: ['Demande', 'badge-gold'], invited: ['Invité', 'badge-blue'], banned: ['Exclu', 'badge-red'] }

const fail = (e) => notify(e.message, 'error')
async function loadGroups() { groups.value = await api('GET', 'groups'); current.value ??= groups.value[0]?.id; if (canModerate.value) reports.value = await api('GET', 'reports') }
async function loadMessages() { messages.value = group.value?.membership === 'active' || session.user.is_admin ? (await api('GET', `groups/${current.value}/messages`)).messages.reverse() : [] }
async function loadPeople() { people.value = group.value?.is_moderator ? await api('GET', `groups/${current.value}/participants`) : [] }
const reload = () => Promise.all([loadMessages(), loadPeople()])
onMounted(() => loadGroups().catch(fail))
watch(current, () => { if (current.value) reload().catch(fail) })
const timer = setInterval(() => { if (current.value && tab.value === 'messages' && document.visibilityState === 'visible') loadMessages().catch(() => {}) }, 8000)
onUnmounted(() => clearInterval(timer))

const act = (user, name, extra = {}) => action.run(async () => { people.value = await api('POST', `groups/${current.value}/participants/${user.user_id ?? user.id}`, { action: name, ...extra }); await loadGroups() }, 'C\'est fait.')
async function send() {
  const body = text.value.trim()
  if (!body) return
  if (await action.run(async () => {
    if (!group.value.rules_accepted) await api('PUT', `groups/${current.value}/preferences`, { accept_rules: true })
    await api('POST', `groups/${current.value}/messages`, { body, client_id: crypto.randomUUID?.() ?? String(Date.now()) })
    await loadMessages()
  })) { text.value = ''; loadGroups().catch(() => {}) }
}
const removeMessage = (m) => confirm('Supprimer ce message pour tout le monde ?') && action.run(async () => { await api('DELETE', `messages/${m.id}`); await Promise.all([loadMessages(), loadGroups()]) }, 'Message supprimé.')
const pin = (m) => action.run(async () => { await api('POST', `messages/${m.id}/pin`, { pinned: !m.pinned }); await loadMessages() })
const dismiss = (r) => action.run(async () => { await api('POST', `reports/${r.id}/dismiss`); await loadGroups() }, 'Signalement classé.')
const update = (data) => action.run(async () => { await api('PUT', `groups/${current.value}`, data); await loadGroups() }, 'Groupe mis à jour.').then((ok) => { if (ok) rules.value = null })

let searchTimer
function searchUsers() { clearTimeout(searchTimer); searchTimer = setTimeout(async () => { invite.value.rows = invite.value.search.length < 2 ? [] : (await api('GET', query('members', { search: invite.value.search }))).data.filter((m) => m.user_id) }, 250) }
</script>

<template>
  <div class="space-y-6">
    <h1 class="h1">Discussions</h1>
    <section v-if="reports.some((r) => r.status === 'open')" class="rounded-xl bg-red-50 border border-red-200 p-5">
      <h2 class="font-semibold text-red-800 mb-3">Messages signalés</h2>
      <ul class="space-y-3"><li v-for="r in reports.filter((r) => r.status === 'open')" :key="r.id" class="bg-white rounded-lg p-4 text-sm"><p class="text-slate-500">{{ r.group.name }} · {{ r.message.author?.name }} · signalé par {{ r.reporter }} : « {{ r.reason }} »</p><p class="my-2 whitespace-pre-line">{{ r.message.text }} <a v-if="r.message.file" :href="r.message.file" target="_blank" class="underline">voir le fichier</a></p><button class="btn btn-sm btn-danger" @click="removeMessage(r.message)">Supprimer le message</button> <button class="btn btn-sm" @click="dismiss(r)">Classer sans suite</button></li></ul>
    </section>
    <div class="flex flex-wrap gap-2"><button v-for="g in groups" :key="g.id" :class="['btn', current === g.id && 'btn-primary']" @click="current = g.id">{{ g.name }}<span v-if="g.pending_requests" class="rounded-full bg-gold-400 text-brand-900 text-xs font-bold px-2">{{ g.pending_requests }}</span></button></div>

    <template v-if="group">
      <div v-if="group.is_moderator" class="card flex flex-wrap items-center gap-3 text-sm"><label class="flex items-center gap-2 flex-1"><input type="checkbox" :checked="group.announcement_only" @change="update({ announcement_only: !group.announcement_only })" /> Mode « annonce seulement » : seuls les modérateurs écrivent</label><button class="btn btn-sm" @click="rules = group.rules">Règles du groupe</button><button v-if="group.type === 'finance'" class="btn btn-sm" @click="invite = { search: '', rows: [] }">Inviter un membre</button></div>
      <p v-if="group.disclaimer" class="rounded-lg bg-gold-100 text-gold-600 text-sm p-3">{{ group.disclaimer }}</p>
      <div v-if="group.is_moderator" class="flex gap-4 border-b border-slate-200 text-sm"><button v-for="[k, l] in [['messages', 'Messages'], ['people', `Participants (${people.length})`]]" :key="k" :class="['pb-2 border-b-2', tab === k ? 'border-brand-700 font-medium' : 'border-transparent text-slate-500']" @click="tab = k">{{ l }}</button></div>

      <div v-if="tab === 'messages' || !group.is_moderator" class="card space-y-4">
        <form class="flex gap-2" @submit.prevent="send"><input v-model="text" class="input" placeholder="Écrire un message" aria-label="Message" maxlength="4000" /><button class="btn btn-primary" aria-label="Envoyer" :disabled="action.busy || !text.trim()"><Send class="size-4" /></button></form>
        <p v-if="!messages.length" class="empty">Aucun message.</p>
        <article v-for="m in messages" :key="m.id" class="flex gap-3 text-sm"><Avatar :src="m.author.photo" :name="m.author.name" /><div class="flex-1 min-w-0"><p><strong>{{ m.author.name }}</strong> <span class="text-slate-500 text-xs">{{ formatDateTime(m.created_at) }}</span> <span v-if="m.pinned" class="badge badge-gold">Épinglé</span></p><p v-if="m.reply_to" class="border-l-2 border-slate-300 pl-2 text-slate-500 text-xs my-1">{{ m.reply_to.author }} : {{ m.reply_to.text }}</p><p v-if="m.removed" class="italic text-slate-500">Message supprimé</p><p class="whitespace-pre-line break-words">{{ m.body }}</p><img v-if="m.type === 'image' && m.file" :src="m.file" alt="Photo envoyée" class="max-h-60 rounded-lg mt-1" /><audio v-else-if="m.type === 'audio' && m.file" :src="m.file" controls class="mt-1 h-9" /><a v-else-if="m.file" :href="m.file" target="_blank" class="text-brand-700 underline">{{ m.file_name }}</a></div><div v-if="!m.removed" class="whitespace-nowrap"><button v-if="group.is_moderator" class="icon-btn" :aria-label="m.pinned ? 'Désépingler' : 'Épingler'" @click="pin(m)"><Pin class="size-4" /></button><button v-if="group.is_moderator || m.mine" class="icon-btn" aria-label="Supprimer" @click="removeMessage(m)"><Trash2 class="size-4" /></button></div></article>
      </div>
      <div v-else class="card p-0 overflow-x-auto"><table class="table"><tbody><tr v-for="p in [...people].sort((a, b) => (b.status === 'requested') - (a.status === 'requested'))" :key="p.user_id"><td class="font-medium">{{ p.name }} <span v-if="p.is_moderator" class="badge badge-blue">Modérateur</span></td><td><span :class="['badge', statuses[p.status][1]]">{{ statuses[p.status][0] }}</span> <span v-if="p.warnings" class="badge badge-gold">{{ p.warnings }} avertissement(s)</span> <span v-if="p.suspended_until && new Date(p.suspended_until) > new Date()" class="badge badge-red">Suspendu jusqu'au {{ formatDate(p.suspended_until) }}</span></td><td class="text-right whitespace-nowrap">
        <template v-if="p.status === 'requested'"><button class="btn btn-sm" @click="act(p, 'reject')">Refuser</button> <button class="btn btn-sm btn-primary" @click="act(p, 'approve')">Accepter</button></template><button v-else-if="p.status === 'banned'" class="btn btn-sm" @click="act(p, 'restore')">Réintégrer</button>
        <template v-else-if="p.status === 'active' && p.user_id !== session.user.id"><button v-if="session.user.is_admin" class="btn btn-sm" @click="act(p, p.is_moderator ? 'unset_moderator' : 'set_moderator')">{{ p.is_moderator ? 'Retirer modérateur' : 'Nommer modérateur' }}</button> <button class="btn btn-sm" @click="sanction = { person: p, action: 'warn', days: 7, reason: '' }">Sanctionner</button></template></td></tr></tbody></table></div>
    </template>

    <Modal v-if="rules !== null" title="Règles du groupe" @close="rules = null"><form class="space-y-4" @submit.prevent="update({ rules })"><textarea v-model="rules" rows="10" class="input" required /><button class="btn btn-primary w-full">Enregistrer</button></form></Modal>
    <Modal v-if="sanction" :title="`Sanctionner ${sanction.person.name}`" @close="sanction = null"><form class="space-y-4" @submit.prevent="act(sanction.person, sanction.action, { days: sanction.days, reason: sanction.reason }).then((ok) => { if (ok) sanction = null })"><label class="block"><span class="label">Mesure</span><select v-model="sanction.action" class="input"><option value="warn">Avertir</option><option value="suspend">Suspendre (ne peut plus écrire)</option><option value="restore">Lever la suspension</option><option value="ban">Exclure du groupe</option></select></label><label v-if="sanction.action === 'suspend'" class="block"><span class="label">Durée en jours</span><input v-model="sanction.days" type="number" min="1" max="365" class="input" /></label><label class="block"><span class="label">Motif, communiqué à la personne</span><input v-model="sanction.reason" class="input" maxlength="250" /></label><button class="btn btn-primary w-full" :disabled="action.busy">Confirmer</button></form></Modal>
    <Modal v-if="invite" title="Inviter dans Liberté financière" @close="invite = null"><input v-model="invite.search" class="input" placeholder="Nom du membre" aria-label="Nom du membre" @input="searchUsers" /><ul class="mt-2 divide-y divide-slate-100"><li v-for="m in invite.rows" :key="m.id" class="flex items-center justify-between py-2 text-sm">{{ m.name }} <button class="btn btn-sm" @click="act({ id: m.user_id }, 'invite')">Inviter</button></li></ul></Modal>
  </div>
</template>
