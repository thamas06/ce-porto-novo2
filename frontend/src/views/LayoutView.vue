<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Bell, BookOpen, Cake, CalendarDays, Home, LogOut, Megaphone, Menu, MessagesSquare, Music, Network, ScrollText, Settings, Sun, User, UserCheck, Users } from 'lucide-vue-next'
import { api, logout, session } from '../api'

const route = useRoute()
const open = ref(false)
const counts = ref({})
const level = { leader: true, admin: session.user.is_admin, super: session.user.is_super }
const items = computed(() => [
  ['/', 'Tableau de bord', Home, 'admin'], ['/comptes', 'Inscriptions et comptes', UserCheck, 'admin', counts.value.pending], ['/membres', 'Membres', Users, 'leader'], ['/anniversaires', 'Anniversaires', Cake, 'leader'],
  ['/departements', 'Départements', Network, 'admin'], ['/annonces', 'Annonces', Megaphone, 'leader'], ['/programmes', 'Programmes', CalendarDays, 'leader'], ['/versets', 'Verset du jour', Sun, 'admin'],
  ['/bibliotheque', 'Bibliothèque', BookOpen, 'admin'], ['/musique', 'Musique', Music, 'leader'], ['/discussions', 'Discussions', MessagesSquare, 'leader', (counts.value.open_reports ?? 0) + (counts.value.group_requests ?? 0)],
  ['/notifications', 'Envoyer une notification', Bell, 'admin'], ['/journal', "Journal d'actions", ScrollText, 'admin'], ['/reglages', 'Réglages', Settings, 'super'], ['/compte', 'Mon compte', User, 'leader'],
].filter((i) => level[i[3]]))

const refresh = () => { if (session.user.is_admin) api('GET', 'admin/dashboard').then((d) => { counts.value = d.totals }).catch(() => {}) }
onMounted(refresh)
watch(() => route.path, () => { open.value = false; refresh() })
</script>

<template>
  <div class="min-h-screen lg:pl-64">
    <div v-if="open" class="fixed inset-0 bg-slate-900/50 z-20 lg:hidden" @click="open = false" />
    <aside :class="['fixed inset-y-0 left-0 w-64 bg-brand-900 text-white flex flex-col z-30 transition-transform lg:translate-x-0', open ? '' : '-translate-x-full']">
      <div class="flex items-center gap-3 px-5 h-16 shrink-0">
        <img :src="session.church.logo || '/favicon.svg'" alt="" class="size-9 rounded-lg object-cover" /><span class="font-semibold leading-tight">{{ session.church.name }}</span>
      </div>
      <nav class="flex-1 overflow-y-auto px-3 py-2 space-y-0.5">
        <RouterLink v-for="[to, label, icon, , count] in items" :key="to" :to="to" :class="['flex items-center gap-3 rounded-lg px-3 py-2 text-sm', route.path === to ? 'bg-white/15 font-medium' : 'text-brand-100 hover:bg-white/10']">
          <component :is="icon" class="size-4.5 shrink-0" /> <span class="flex-1">{{ label }}</span>
          <span v-if="count" class="rounded-full bg-gold-400 text-brand-900 text-xs font-bold px-2">{{ count }}</span>
        </RouterLink>
      </nav>
      <div class="p-4 border-t border-white/15 flex items-center gap-2">
        <div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">{{ session.user.name }}</p><p class="text-xs text-brand-100">{{ session.user.role_label }}</p></div>
        <button class="p-2 rounded-lg hover:bg-white/10" aria-label="Se déconnecter" title="Se déconnecter" @click="logout"><LogOut class="size-4.5" /></button>
      </div>
    </aside>
    <header class="lg:hidden sticky top-0 z-10 bg-white border-b border-slate-200 h-14 px-4 flex items-center gap-3"><button class="icon-btn" aria-label="Menu" @click="open = true"><Menu class="size-5" /></button><span class="font-semibold">{{ session.church.name }}</span></header>
    <main class="max-w-6xl mx-auto p-4 sm:p-8"><RouterView /></main>
  </div>
</template>
