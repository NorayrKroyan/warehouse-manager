<script setup>
import { reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'

const form = reactive({
  company_name: '',
  registration_number: '',
  name: '',
  email: '',
  phone: '',
  password: '',
  password_confirmation: '',
})
const error = ref('')
const success = ref('')
const loading = ref(false)

async function submit() {
  loading.value = true
  error.value = ''
  success.value = ''

  try {
    const { data } = await http.post('/register', form)
    success.value = data.message
    form.company_name = ''
    form.registration_number = ''
    form.name = ''
    form.email = ''
    form.phone = ''
    form.password = ''
    form.password_confirmation = ''
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="auth-page">
    <form class="auth-card wide" @submit.prevent="submit">
      <div class="auth-logo">UI</div>
      <h1>Register your company</h1>
      <p>Create the company administrator account. Approval and status emails will be sent automatically.</p>
      <AlertMessage :message="error" />
      <AlertMessage v-if="success" :message="success" class="success" />
      <div class="form-grid">
        <label>Company name<input v-model="form.company_name" required /></label>
        <label>Registration number<input v-model="form.registration_number" /></label>
        <label>Your name<input v-model="form.name" required /></label>
        <label>Email<input v-model="form.email" type="email" required /></label>
        <label>Phone<input v-model="form.phone" /></label>
        <span></span>
        <label>Password<input v-model="form.password" type="password" minlength="8" required /></label>
        <label>Confirm password<input v-model="form.password_confirmation" type="password" required /></label>
      </div>
      <button class="primary" :disabled="loading">{{ loading ? 'Submitting…' : 'Register company' }}</button>
      <RouterLink to="/login">Back to sign in</RouterLink>
    </form>
  </div>
</template>
