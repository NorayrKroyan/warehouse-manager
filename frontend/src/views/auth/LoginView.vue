<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'

const router = useRouter()
const auth = useAuthStore()
const email = ref('')
const password = ref('')
const error = ref('')
const loading = ref(false)

async function submit() {
  loading.value = true
  error.value = ''

  try {
    await auth.login({ email: email.value, password: password.value, device_name: 'web-browser' })
    router.push(auth.isSuperAdmin && !auth.activeCompanyId ? '/admin/companies' : '/')
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="auth-page">
    <form class="auth-card" @submit.prevent="submit">
      <div class="auth-logo">UI</div>
      <h1>Sign in</h1>
      <p>Inventory, driver loads, deliveries and customer stock.</p>
      <AlertMessage :message="error" />
      <label>Email<input v-model="email" type="email" required autocomplete="email" /></label>
      <label>Password<input v-model="password" type="password" required autocomplete="current-password" /></label>
      <button class="primary" :disabled="loading">{{ loading ? 'Signing in…' : 'Sign in' }}</button>
      <RouterLink to="/register">Register a company</RouterLink>
    </form>
  </div>
</template>
