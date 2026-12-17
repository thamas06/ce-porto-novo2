<script setup>
import { computed } from 'vue'

const props = defineProps({ title: String, rows: Array })
const max = computed(() => Math.max(1, ...props.rows.map((r) => r.count)))
</script>

<template>
  <section class="card">
    <h2 class="font-semibold text-slate-900 mb-4">{{ title }}</h2>
    <p v-if="!rows.length" class="text-sm text-slate-500">Aucune donnée</p>
    <ul class="space-y-2.5">
      <li v-for="r in rows" :key="r.label" class="grid grid-cols-[8rem_1fr_2.5rem] items-center gap-3 text-sm">
        <span class="truncate text-slate-600" :title="r.label">{{ r.label }}</span>
        <span class="h-2.5 rounded-full bg-slate-100"><span class="block h-full rounded-full bg-brand-600" :style="{ width: `${(r.count / max) * 100}%` }" /></span>
        <span class="text-right font-medium tabular-nums">{{ r.count }}</span>
      </li>
    </ul>
  </section>
</template>
