<script setup>
import { computed, onMounted, ref } from 'vue'
import { api, notify } from '../api'
import Bars from '../components/Bars.vue'

const d = ref(null)
onMounted(() => api('GET', 'admin/dashboard').then((r) => { d.value = r }).catch((e) => notify(e.message, 'error')))
const month = (m) => new Intl.DateTimeFormat('fr-FR', { month: 'short' }).format(new Date(`${m}-15`))
const max = computed(() => Math.max(1, ...d.value.growth.map((g) => g.count)))
const todo = computed(() => [
  [d.value.totals.pending, 'inscription(s) à valider', '/comptes'], [d.value.totals.open_reports, 'message(s) signalé(s)', '/discussions'],
  [d.value.totals.group_requests, "demande(s) d'accès à un groupe", '/discussions'], [d.value.totals.deletion_requests, 'demande(s) de suppression de données', '/comptes?demandes=1'],
].filter((t) => t[0]))
</script>

<template>
  <div v-if="d" class="space-y-6">
    <h1 class="h1">Tableau de bord</h1>
    <section v-if="todo.length" class="rounded-xl bg-gold-100 p-5">
      <h2 class="font-semibold text-gold-600 mb-2">À traiter</h2>
      <ul class="space-y-1 text-sm"><li v-for="[n, label, to] in todo" :key="label"><RouterLink :to="to" class="underline"><strong>{{ n }}</strong> {{ label }}</RouterLink></li></ul>
    </section>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <div v-for="[label, value, sub] in [['Membres', d.totals.members, `${d.totals.active_members} actifs`], ['Comptes', d.totals.accounts, `${d.totals.connected_7d} connectés cette semaine`], ['Messages', d.totals.messages_7d, 'dans les groupes, sur 7 jours'], ['Contenus', d.totals.resources + d.totals.songs, `${d.totals.resources} ressources, ${d.totals.songs} chants`]]" :key="label" class="card">
        <p class="text-sm text-slate-500">{{ label }}</p><p class="text-3xl font-bold text-slate-900 my-1">{{ value }}</p><p class="text-xs text-slate-500">{{ sub }}</p>
      </div>
    </div>
    <section class="card">
      <h2 class="font-semibold text-slate-900 mb-4">Nouveaux membres par mois</h2>
      <div class="flex items-end gap-1 sm:gap-2 h-40">
        <div v-for="g in d.growth" :key="g.month" class="flex-1 min-w-0 flex flex-col items-center justify-end h-full text-[10px] sm:text-xs text-slate-500">
          <span class="font-medium text-slate-700">{{ g.count || '' }}</span><span class="w-full max-w-10 rounded-t bg-brand-600" :style="{ height: `${(g.count / max) * 75}%`, minHeight: g.count ? '4px' : '1px' }" /><span class="mt-1 max-w-full truncate">{{ month(g.month) }}</span>
        </div>
      </div>
    </section>
    <div class="grid lg:grid-cols-2 gap-6">
      <Bars title="Répartition par âge" :rows="d.ages" /><Bars title="Par département" :rows="d.departments" />
      <Bars title="Par sexe" :rows="d.genders" /><Bars title="Les plus écoutés" :rows="[...d.top_resources, ...d.top_songs].sort((a, b) => b.plays - a.plays).slice(0, 7).map((t) => ({ label: t.title, count: t.plays }))" />
    </div>
  </div>
</template>
