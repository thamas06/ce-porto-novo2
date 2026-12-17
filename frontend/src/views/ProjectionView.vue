<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'

const id = useRoute().params.id
const song = ref(null)
const error = ref('')
const index = ref(0)
const scale = ref(1)
const black = ref(false)
const slides = computed(() => {
  const text = song.value.lyrics.replace(/^\[\d+:\d+(\.\d+)?\]\s*/gm, '')
  // Au plus 6 lignes par diapositive, pour rester lisible du fond de la salle.
  return text.split(/\n\s*\n/).flatMap((b) => { const l = b.trim().split('\n'); return Array.from({ length: Math.ceil(l.length / 6) }, (_, i) => l.slice(i * 6, i * 6 + 6).join('\n')) }).filter(Boolean)
})
const go = (n) => { index.value = Math.min(slides.value.length - 1, Math.max(0, index.value + n)) }
function key(e) {
  if (['ArrowRight', 'PageDown', ' ', 'Enter'].includes(e.key)) { e.preventDefault(); go(1) } else if (['ArrowLeft', 'PageUp'].includes(e.key)) go(-1)
  else if (e.key === '+') scale.value = Math.min(2, scale.value + 0.1); else if (e.key === '-') scale.value = Math.max(0.5, scale.value - 0.1)
  else if (e.key === 'b') black.value = !black.value; else if (e.key === 'f') document.documentElement.requestFullscreen?.()
}
onMounted(async () => {
  window.addEventListener('keydown', key)
  try { song.value = await api('GET', `songs/${id}`) } catch (e) { error.value = e.message }
})
onUnmounted(() => window.removeEventListener('keydown', key))
</script>

<template>
  <main class="fixed inset-0 bg-black text-white flex flex-col select-none" @click="go(1)">
    <p v-if="error" class="m-auto">{{ error }}</p>
    <template v-else-if="song">
      <p v-show="!black" class="flex-1 flex items-center justify-center text-center whitespace-pre-line font-semibold px-[4vw] leading-tight" :style="{ fontSize: `calc(min(6.2vw, 10vh) * ${scale})` }">{{ slides[index] }}</p><span v-show="black" class="flex-1" />
      <footer class="flex items-center gap-4 px-6 py-3 text-sm text-white/40 hover:text-white" @click.stop><span class="flex-1">{{ song.title }}</span><button @click="go(-1)">◀ Précédent</button><span>{{ index + 1 }} / {{ slides.length }}</span><button @click="go(1)">Suivant ▶</button><span class="hidden md:inline">F : plein écran · B : écran noir · + / − : taille</span></footer>
    </template>
  </main>
</template>
