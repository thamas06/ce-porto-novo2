<script setup>
defineProps({ src: String, name: String, size: { type: String, default: 'size-9 text-xs' } })
const initials = (n = '') => n.split(' ').filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
</script>

<template>
  <img v-if="src" :src="src" alt="" :class="[size, 'rounded-full object-cover shrink-0']" />
  <span v-else :class="[size, 'rounded-full bg-brand-100 text-brand-700 font-semibold flex items-center justify-center shrink-0']" aria-hidden="true">{{ initials(name) }}</span>
</template>
