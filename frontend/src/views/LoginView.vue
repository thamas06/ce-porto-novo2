<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { login, session } from '../api'

const router = useRouter()
const form = ref({ identifier: '', password: '' })
const error = ref('')
const busy = ref(false)

async function submit() {
  busy.value = true
  error.value = ''
  try {
    await login(form.value.identifier, form.value.password)
    router.push('/')
  } catch (e) {
    error.value = e.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="min-h-screen grid place-items-center bg-brand-900 p-4">
    <div class="w-full max-w-sm">
      <div class="text-center text-white mb-8">
        <img :src="session.church.logo || '/favicon.svg'" alt="" class="size-16 rounded-2xl mx-auto mb-4 object-cover" />
        <h1 class="text-2xl font-bold">{{ session.church.name }}</h1>
        <p class="text-brand-100">Panneau d'administration</p>
      </div>
      <form class="card space-y-4" @submit.prevent="submit">
        <p v-if="error" role="alert" class="rounded-lg bg-red-50 text-red-800 text-sm p-3">{{ error }}</p>
        <label class="block"><span class="label">Téléphone ou e-mail</span><input v-model="form.identifier" class="input" required autocomplete="username" autofocus /></label>
        <label class="block"><span class="label">Mot de passe</span><input v-model="form.password" type="password" class="input" required autocomplete="current-password" /></label>
        <button class="btn btn-primary w-full" :disabled="busy">{{ busy ? 'Connexion…' : 'Se connecter' }}</button>
        <p class="text-xs text-slate-500 text-center">Mot de passe oublié ? Demandez un code dans l'application mobile.</p>
      </form>
    </div>
  </main>
</template>
