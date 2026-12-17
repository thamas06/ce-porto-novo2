<script setup>
import { onMounted, ref } from 'vue'
import { api, formatDateTime, notify } from '../api'
import { useAction } from '../useList'

const action = useAction()
const empty = () => ({ current_password: '', password: '', password_confirmation: '' })
const form = ref(empty())
const sessions = ref([])
const load = () => api('GET', 'auth/sessions').then((s) => { sessions.value = s }).catch((e) => notify(e.message, 'error'))
onMounted(load)
const save = () => action.run(() => api('PUT', 'me/password', form.value), 'Mot de passe modifié. Vos autres appareils sont déconnectés.').then((ok) => { if (ok) { form.value = empty(); load() } })
const revoke = (s) => action.run(() => api('DELETE', `auth/sessions/${s.id}`), 'Appareil déconnecté.').then(load)
</script>

<template>
  <div class="space-y-6 max-w-xl">
    <h1 class="h1">Mon compte</h1>
    <form class="card space-y-4" @submit.prevent="save"><h2 class="font-semibold">Changer le mot de passe</h2><label class="block"><span class="label">Mot de passe actuel</span><input v-model="form.current_password" type="password" class="input" required autocomplete="current-password" /></label><label class="block"><span class="label">Nouveau mot de passe</span><input v-model="form.password" type="password" minlength="6" class="input" required autocomplete="new-password" /></label><label class="block"><span class="label">Confirmation</span><input v-model="form.password_confirmation" type="password" class="input" required autocomplete="new-password" /></label><button class="btn btn-primary" :disabled="action.busy">Enregistrer</button></form>
    <section class="card"><h2 class="font-semibold mb-2">Appareils connectés</h2><ul class="divide-y divide-slate-100 text-sm"><li v-for="s in sessions" :key="s.id" class="flex items-center gap-3 py-3"><div class="flex-1 min-w-0"><p class="truncate">{{ s.device }}</p><p class="text-xs text-slate-500">{{ formatDateTime(s.last_used_at) }}</p></div><span v-if="s.current" class="badge badge-green">Cet appareil</span><button v-else class="btn btn-sm" @click="revoke(s)">Déconnecter</button></li></ul></section>
  </div>
</template>
