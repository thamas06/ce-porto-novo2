<script setup>
defineProps({ list: Object })
</script>

<template>
  <div class="flex items-center justify-between px-4 py-3 text-sm text-slate-500">
    <span>{{ list.total }} résultat(s)</span>
    <span v-if="list.last > 1" class="flex items-center gap-2">
      <button class="btn btn-sm" :disabled="list.page <= 1" @click="list.page--">Précédent</button> {{ list.page }} / {{ list.last }}
      <button class="btn btn-sm" :disabled="list.page >= list.last" @click="list.page++">Suivant</button>
    </span>
  </div>
</template>
