<script setup>
/** Arrivée d'un lien partagé : ouvre la page dans l'application. */
import { onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { session } from '../api'

const { type, id } = useRoute().params
const link = `ceportonovo://ouvrir/${type}/${id}`
onMounted(() => { if (/Android|iPhone|iPad/i.test(navigator.userAgent)) location.href = link })
</script>

<template>
  <main class="min-h-screen grid place-items-center bg-brand-900 p-4">
    <div class="card max-w-sm text-center space-y-4">
      <h1 class="h1">{{ session.church.name }}</h1>
      <p>Ce contenu s'ouvre dans l'application de l'église, sur votre téléphone.</p>
      <a :href="link" class="btn btn-primary w-full">Ouvrir dans l'application</a>
    </div>
  </main>
</template>
