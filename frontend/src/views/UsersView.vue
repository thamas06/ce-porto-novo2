<script setup>
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, formatDate, formatDateTime, session } from '../api'
import { useAction, useList } from '../useList'
import Avatar from '../components/Avatar.vue'
import Modal from '../components/Modal.vue'
import Pager from '../components/Pager.vue'

const route = useRoute()
const list = useList('admin/users', route.query.demandes ? { status: '', deletion: 1 } : { status: 'pending', deletion: '' })
const action = useAction()
const review = ref(null)
const merge = ref('')
const statuses = { pending: ['En attente', 'badge-gold'], active: ['Actif', 'badge-green'], suspended: ['Suspendu', 'badge-red'] }
const tabs = [['pending', '', 'À valider'], ['active', '', 'Actifs'], ['suspended', '', 'Suspendus'], ['', 1, 'Demandes de suppression']]

function open(u) { review.value = u; merge.value = u.matches[0]?.id ?? '' }
async function go(fn, message) { if (await action.run(fn, message)) { review.value = null; list.load() } }
const approve = (u) => go(() => api('POST', `admin/users/${u.id}/approve`, { merge_member_id: merge.value || null }), `${u.name} est validé.`)
const reject = (u) => confirm(`Refuser ${u.name} ? Ses informations seront effacées.`) && go(() => api('POST', `admin/users/${u.id}/reject`), 'Inscription refusée.')
const setStatus = (u, status) => go(() => api('PUT', `admin/users/${u.id}`, { status }), 'Compte mis à jour.')
const disconnect = (u) => go(() => api('POST', `admin/users/${u.id}/disconnect`), 'Tous ses appareils sont déconnectés.')
const remove = (u) => confirm(`Supprimer définitivement le compte, la fiche et les messages de ${u.name} ? C'est irréversible.`) && go(() => api('DELETE', `admin/users/${u.id}`), 'Données supprimées.')
async function setRole(u, e) {
  const role = e.target.value
  if (!confirm(`Donner à ${u.name} le rôle « ${list.extra.roles[role]} » ?`)) { e.target.value = u.role; return }
  await go(() => api('PUT', `admin/users/${u.id}`, { role }), 'Rôle modifié.')
  list.load()
}
const editable = (u) => u.id !== session.user.id && (session.user.is_super || !['admin', 'super_admin'].includes(u.role))
</script>

<template>
  <div class="space-y-6">
    <h1 class="h1">Inscriptions et comptes</h1>
    <div class="flex flex-wrap gap-2">
      <button v-for="[status, deletion, label] in tabs" :key="label" :class="['btn', list.filters.status === status && list.filters.deletion === deletion && 'btn-primary']" @click="Object.assign(list.filters, { status, deletion })">{{ label }}<span v-if="status && list.extra.counts?.[status]">({{ list.extra.counts[status] }})</span></button>
      <input v-model="list.filters.search" type="search" class="input sm:w-64 sm:ml-auto" placeholder="Nom, téléphone, e-mail" aria-label="Rechercher" />
    </div>
    <div class="card p-0 overflow-x-auto">
      <p v-if="!list.loading && !list.rows.length" class="empty">{{ list.filters.status === 'pending' ? 'Aucune inscription à valider.' : 'Aucun compte.' }}</p>
      <table v-else class="table">
        <thead><tr><th>Nom</th><th>Contact</th><th>Rôle</th><th>Dernière connexion</th><th></th></tr></thead>
        <tbody>
          <tr v-for="u in list.rows" :key="u.id">
            <td><span class="flex items-center gap-3 font-medium text-slate-900"><Avatar :src="u.member?.photo" :name="u.name" /> {{ u.name }}</span></td>
            <td>{{ u.phone ?? u.email }} <span v-if="!u.verified && u.status === 'pending'" class="badge badge-red">non vérifié</span></td>
            <td><select v-if="u.status === 'active' && editable(u)" :value="u.role" class="input w-auto" :aria-label="`Rôle de ${u.name}`" @change="setRole(u, $event)"><option v-for="(label, key) in list.extra.roles" :key="key" :value="key" :disabled="!session.user.is_super && ['admin', 'super_admin'].includes(key)">{{ label }}</option></select><span v-else :class="['badge', statuses[u.status][1]]">{{ u.status === 'active' ? list.extra.roles[u.role] : statuses[u.status][0] }}</span></td>
            <td class="text-slate-500">{{ formatDateTime(u.last_login_at) }}</td>
            <td class="text-right"><button v-if="editable(u)" class="btn btn-sm" :class="u.status === 'pending' && 'btn-primary'" @click="open(u)">{{ u.status === 'pending' ? 'Examiner' : 'Gérer' }}</button></td>
          </tr>
        </tbody>
      </table>
      <Pager :list="list" />
    </div>

    <Modal v-if="review" :title="review.name" @close="review = null">
      <div class="flex gap-4 items-center mb-4"><Avatar :src="review.member?.photo" :name="review.name" size="size-16 text-lg" /><div class="text-sm text-slate-600"><p>Inscrit le {{ formatDateTime(review.created_at) }}</p><p v-if="review.deletion_requested_at" class="text-red-700 font-medium">Suppression demandée le {{ formatDateTime(review.deletion_requested_at) }}</p></div></div>
      <dl v-if="review.member" class="grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
        <template v-for="[k, v] in [['Téléphone', review.member.phone], ['E-mail', review.email], ['Naissance', `${formatDate(review.member.birth_date)} (${review.member.age} ans)`], ['Sexe', review.member.gender_label], ['Profession', review.member.profession], ['Quartier', review.member.address]]" :key="k"><dt class="text-slate-500">{{ k }}</dt><dd>{{ v || '—' }}</dd></template>
      </dl>
      <template v-if="review.status === 'pending'">
        <fieldset v-if="review.matches.length" class="mt-5 rounded-lg bg-gold-100 p-4 text-sm space-y-2">
          <legend class="sr-only">Fiche existante</legend><p class="font-medium">Cette personne semble déjà recensée. Relier l'inscription à sa fiche ?</p>
          <label v-for="m in review.matches" :key="m.id" class="flex gap-2"><input v-model="merge" type="radio" :value="m.id" /> {{ m.name }}, {{ m.phone || 'sans téléphone' }}, {{ formatDate(m.birth_date) }}</label>
          <label class="flex gap-2"><input v-model="merge" type="radio" value="" /> Non, c'est une autre personne</label>
        </fieldset>
        <div class="flex justify-end gap-2 mt-6"><button class="btn" :disabled="action.busy" @click="reject(review)">Refuser</button><button class="btn btn-primary" :disabled="action.busy" @click="approve(review)">Valider l'inscription</button></div>
      </template>
      <div v-else class="flex flex-wrap justify-end gap-2 mt-6">
        <button class="btn" :disabled="action.busy" @click="disconnect(review)">Déconnecter ses appareils</button>
        <button v-if="review.status === 'active'" class="btn" :disabled="action.busy" @click="setStatus(review, 'suspended')">Suspendre</button><button v-else class="btn btn-primary" :disabled="action.busy" @click="setStatus(review, 'active')">Réactiver</button>
        <button v-if="session.user.is_super" class="btn btn-danger" :disabled="action.busy" @click="remove(review)">Supprimer les données</button>
      </div>
    </Modal>
  </div>
</template>
