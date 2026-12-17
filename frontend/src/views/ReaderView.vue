<script setup>
/** Lecteur PDF, affiché par l'application mobile. */
import { nextTick, onMounted, ref } from 'vue'
import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs'
import worker from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'

pdfjs.GlobalWorkerOptions.workerSrc = worker
const pages = ref(0)
const error = ref('')
const zoom = ref(1)
const canvases = ref([])
const src = new URLSearchParams(location.search).get('src') ?? ''
let doc
let observer

async function render(canvas) {
  const key = String(zoom.value)
  if (canvas.dataset.done === key) return
  canvas.dataset.done = key
  const page = await doc.getPage(Number(canvas.dataset.page))
  const width = Math.min(window.innerWidth, 1000) * zoom.value
  const ratio = Math.min(2, window.devicePixelRatio || 1)
  const viewport = page.getViewport({ scale: (width / page.getViewport({ scale: 1 }).width) * ratio })
  Object.assign(canvas, { width: viewport.width, height: viewport.height })
  canvas.style.width = `${width}px`
  canvas.style.height = `${viewport.height / ratio}px`
  await page.render({ canvas, viewport }).promise
}
function watchPages() {
  observer?.disconnect()
  // Seules les pages proches de l'écran sont dessinées : un livre de 300 pages reste léger.
  observer = new IntersectionObserver((entries) => entries.forEach((e) => e.isIntersecting && render(e.target).catch(() => {})), { rootMargin: '800px' })
  canvases.value.forEach((c) => observer.observe(c))
}
function setZoom(z) { zoom.value = Math.min(3, Math.max(1, z)); watchPages() }

onMounted(async () => {
  // Uniquement nos propres fichiers.
  if (!/^\/api\/files\/media\//.test(src)) { error.value = 'Document introuvable.'; return }
  try {
    doc = await pdfjs.getDocument({ url: src, isEvalSupported: false }).promise
    pages.value = doc.numPages
    await nextTick()
    watchPages()
  } catch { error.value = "Ce document n'a pas pu être ouvert. Fermez puis réessayez." }
})
</script>

<template>
  <main class="min-h-screen bg-slate-200">
    <p v-if="error" class="p-8 text-center">{{ error }}</p><p v-else-if="!pages" class="p-8 text-center text-slate-600">Chargement…</p>
    <div class="overflow-x-auto"><canvas v-for="n in pages" :key="n" ref="canvases" :data-page="n" class="block mx-auto mb-2 bg-white" style="width: 100%; max-width: 1000px; aspect-ratio: 0.707" /></div>
    <div v-if="pages" class="fixed bottom-4 right-4 flex gap-2"><button class="btn size-12 text-xl shadow" aria-label="Réduire" @click="setZoom(zoom - 0.5)">−</button><button class="btn size-12 text-xl shadow" aria-label="Agrandir" @click="setZoom(zoom + 0.5)">+</button></div>
  </main>
</template>
