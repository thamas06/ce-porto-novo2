<script setup>
import { ref } from 'vue'

defineProps({ label: String, accept: String, current: String, help: String })
const model = defineModel()
const preview = ref(null)
function pick(e) {
  model.value = e.target.files[0] ?? undefined
  preview.value = model.value?.type.startsWith('image/') ? URL.createObjectURL(model.value) : null
}
</script>

<template>
  <label class="block">
    <span class="label">{{ label }}</span>
    <span class="flex items-center gap-3">
      <img v-if="preview || (current && accept?.startsWith('image'))" :src="preview || current" alt="" class="size-14 rounded-lg object-cover" />
      <span v-else-if="current" class="badge badge-green">Fichier présent</span>
      <input type="file" :accept="accept" class="text-sm min-w-0" @change="pick" />
    </span>
    <span v-if="help" class="block text-xs text-slate-500 mt-1">{{ help }}</span>
  </label>
</template>
