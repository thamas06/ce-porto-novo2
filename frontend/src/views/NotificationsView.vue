<script setup>
import { onMounted, ref } from 'vue'
import { api, notify } from '../api'
import { useAction } from '../useList'

const action = useAction()
const departments = ref([])
const empty = () => ({ title: '', body: '', target: 'all', department_id: '' })
const form = ref(empty())
onMounted(() => api('GET', 'my-departments').then((d) => { departments.value = d }).catch(() => {}))
const send = () => confirm('Envoyer cette notification maintenant ?') && action.run(async () => { const r = await api('POST', 'admin/notifications', { ...form.value, department_id: form.value.department_id || null }); notify(`Envoyée à ${r.count} personne(s).`); form.value = empty() })
</script>

<template>
  <div class="space-y-6 max-w-xl">
    <div><h1 class="h1">Envoyer une notification</h1><p class="text-sm text-slate-500">Un court message sur le téléphone des membres. Pour une information durable, créez plutôt une annonce.</p></div>
    <form class="card space-y-4" @submit.prevent="send"><label class="block"><span class="label">Pour</span><select v-model="form.target" class="input"><option value="all">Toute l'église</option><option value="leaders">Les leaders</option><option value="department">Un département</option><option value="finance">Le groupe Liberté financière</option></select></label><label v-if="form.target === 'department'" class="block"><span class="label">Département</span><select v-model="form.department_id" class="input" required><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label><label class="block"><span class="label">Titre *</span><input v-model="form.title" class="input" maxlength="100" required /></label><label class="block"><span class="label">Message *</span><textarea v-model="form.body" class="input" rows="3" maxlength="500" required /></label><button class="btn btn-primary w-full" :disabled="action.busy">Envoyer</button></form>
  </div>
</template>
