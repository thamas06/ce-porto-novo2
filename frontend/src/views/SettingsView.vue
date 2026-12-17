<script setup>
import { onMounted, ref } from 'vue'
import { api, notify, session, toForm } from '../api'
import { useAction } from '../useList'
import FileField from '../components/FileField.vue'

const form = ref(null)
const logo = ref()
const action = useAction()
onMounted(() => api('GET', 'admin/settings').then((s) => { form.value = s }).catch((e) => notify(e.message, 'error')))
const save = () => action.run(async () => { const { logo: _, logo_url, sms_ready, ...data } = form.value; form.value = await api('POST', 'admin/settings', toForm({ ...data, logo: logo.value })); session.church = await api('GET', 'church') }, 'Réglages enregistrés.')
</script>

<template>
  <div v-if="form" class="space-y-6 max-w-2xl">
    <h1 class="h1">Réglages</h1>
    <p v-if="!form.sms_ready" class="rounded-lg bg-gold-100 text-gold-600 text-sm p-4">L'envoi de SMS n'est pas configuré : les codes de connexion ne partent pas vers les téléphones. Voir <code>SMS_DRIVER</code> dans la documentation.</p>
    <form class="card space-y-4" @submit.prevent="save">
      <FileField v-model="logo" label="Logo" accept="image/*" :current="form.logo_url" />
      <div class="grid sm:grid-cols-2 gap-4"><label><span class="label">Nom de l'église *</span><input v-model="form.church_name" class="input" required /></label><label><span class="label">Phrase d'accueil</span><input v-model="form.welcome" class="input" /></label><label><span class="label">Téléphone</span><input v-model="form.phone" class="input" /></label><label><span class="label">E-mail</span><input v-model="form.email" type="email" class="input" /></label><label class="sm:col-span-2"><span class="label">Adresse</span><input v-model="form.address" class="input" /></label><label><span class="label">Couleur de l'application</span><input v-model="form.primary_color" type="color" class="input h-10 p-1" /></label><span /><label><span class="label">Heure du verset du jour</span><input v-model="form.verse_time" type="time" class="input" required /></label><label><span class="label">Heure des anniversaires</span><input v-model="form.birthday_time" type="time" class="input" required /></label></div>
      <label class="block"><span class="label">Message d'anniversaire ({prenom} est remplacé)</span><textarea v-model="form.birthday_message" rows="2" class="input" required /></label><label class="block"><span class="label">Texte de consentement, affiché à l'inscription</span><textarea v-model="form.privacy_text" rows="5" class="input" required /></label>
      <button class="btn btn-primary" :disabled="action.busy">Enregistrer</button>
    </form>
  </div>
</template>
