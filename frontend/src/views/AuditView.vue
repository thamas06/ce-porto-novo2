<script setup>
import { formatDateTime } from '../api'
import { useList } from '../useList'
import Pager from '../components/Pager.vue'

const list = useList('admin/audit')
const labels = {
  'member.created': 'Fiche créée', 'member.updated': 'Fiche modifiée', 'member.deleted': 'Fiche supprimée', 'members.exported': 'Liste exportée', 'department.saved': 'Département enregistré', 'department.deleted': 'Département supprimé',
  'resource.saved': 'Ressource enregistrée', 'resource.deleted': 'Ressource supprimée', 'song.saved': 'Chant enregistré', 'song.deleted': 'Chant supprimé', 'verse.saved': 'Verset enregistré', 'verse.deleted': 'Verset supprimé',
  'program.saved': 'Programme enregistré', 'program.deleted': 'Programme supprimé', 'program.cancelled_date': 'Date annulée', 'announcement.saved': 'Annonce enregistrée', 'announcement.deleted': 'Annonce supprimée',
  'user.approved': 'Inscription validée', 'user.rejected': 'Inscription refusée', 'user.updated': 'Compte modifié', 'user.disconnected': 'Appareils déconnectés', 'user.deleted': 'Données supprimées', 'settings.updated': 'Réglages modifiés', 'notification.sent': 'Notification envoyée',
  'message.removed': 'Message supprimé', 'group.updated': 'Groupe modifié', 'group.approve': 'Accès au groupe accepté', 'group.reject': 'Accès au groupe refusé', 'group.invite': 'Invitation au groupe', 'group.warn': 'Avertissement', 'group.suspend': 'Suspension', 'group.restore': 'Accès rétabli', 'group.ban': 'Exclusion', 'group.set_moderator': 'Modérateur nommé', 'group.unset_moderator': 'Modérateur retiré',
}
const details = (d) => (d ? Object.entries(d).map(([k, v]) => `${k} : ${typeof v === 'object' ? (Array.isArray(v) ? v.join(', ') : JSON.stringify(v)) : v}`).join(' · ') : '')
</script>

<template>
  <div class="space-y-6">
    <h1 class="h1">Journal d'actions</h1><input v-model="list.filters.search" type="search" class="input sm:max-w-sm" placeholder="Rechercher" aria-label="Rechercher" />
    <div class="card p-0 overflow-x-auto"><p v-if="!list.loading && !list.rows.length" class="empty">Aucune action.</p><table v-else class="table"><thead><tr><th>Date</th><th>Par</th><th>Action</th><th>Détail</th></tr></thead><tbody><tr v-for="l in list.rows" :key="l.id"><td class="whitespace-nowrap text-slate-500">{{ formatDateTime(l.created_at) }}</td><td>{{ l.user_name }}</td><td>{{ labels[l.action] ?? l.action }}</td><td><span class="font-medium">{{ l.subject }}</span> <span class="text-slate-500">{{ details(l.details) }}</span></td></tr></tbody></table><Pager :list="list" /></div>
  </div>
</template>
