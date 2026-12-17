<script setup>
import { logout, session } from '../api'
</script>

<template>
  <main class="min-h-screen grid place-items-center p-4">
    <div class="card max-w-md text-center space-y-4">
      <h1 class="h1">Bonjour {{ session.user.name }}</h1>
      <p v-if="session.user.status === 'pending'">Votre inscription attend d'être validée par l'église.</p>
      <p>Ce site est réservé aux responsables. Retrouvez les messages, les chants et les discussions dans l'application mobile.</p>
      <button class="btn" @click="logout">Se déconnecter</button>
    </div>
  </main>
</template>
