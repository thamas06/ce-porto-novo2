<script setup>
import { ref, watch } from 'vue'
import { api, notify } from '../api'
import Avatar from '../components/Avatar.vue'

const month = ref(new Date().getMonth() + 1)
const rows = ref([])
const names = Array.from({ length: 12 }, (_, i) => new Intl.DateTimeFormat('fr-FR', { month: 'long' }).format(new Date(2024, i, 15)))
watch(month, () => api('GET', `members/birthdays?month=${month.value}`).then((r) => { rows.value = r }).catch((e) => notify(e.message, 'error')), { immediate: true })
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center gap-3"><h1 class="h1 flex-1">Anniversaires</h1><select v-model="month" class="input w-auto" aria-label="Mois"><option v-for="(n, i) in names" :key="n" :value="i + 1">{{ n }}</option></select></div>
    <div class="card">
      <p v-if="!rows.length" class="empty">Aucun anniversaire en {{ names[month - 1] }}.</p>
      <ul class="divide-y divide-slate-100"><li v-for="b in rows" :key="b.id" class="flex items-center gap-4 py-3"><span class="w-10 text-center text-xl font-bold text-brand-700">{{ b.day }}</span><Avatar :src="b.photo" :name="b.name" /><span class="flex-1 font-medium">{{ b.name }}</span><span class="text-sm text-slate-500">{{ b.age }} ans</span><span v-if="b.today" class="badge badge-gold">Aujourd'hui</span></li></ul>
    </div>
  </div>
</template>
