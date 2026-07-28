<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import http, { errorMessage } from '../../api/http'
import { useAuthStore } from '../../stores/auth'
import AlertMessage from '../../components/AlertMessage.vue'
import StatusBadge from '../../components/StatusBadge.vue'

const router = useRouter()
const auth = useAuthStore()
const rows = ref([])
const error = ref('')
const success = ref('')
const showForm = ref(false)
const busy = ref(false)

const form = reactive({
  name: '',
  registration_number: '',
  email: '',
  phone: '',
  address: '',
  admin_name: '',
  admin_email: '',
  admin_password: '',
})

async function load() {
  error.value = ''

  try {
    rows.value = (
      await http.get('/admin/companies', { params: { per_page: 200 } })
    ).data.data

    auth.companies = rows.value.filter((company) => company.status === 'active')
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function approve(company) {
  error.value = ''
  success.value = ''

  try {
    await http.post(`/admin/companies/${company.id}/approve`)
    success.value = `${company.name} approved.`
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function setStatus(id, status) {
  error.value = ''

  try {
    await http.patch(`/admin/companies/${id}/status`, { status })
    await load()
    await auth.ensureCompanySelected()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function create() {
  error.value = ''
  success.value = ''

  try {
    const { data } = await http.post('/admin/companies', {
      ...form,
      admin_password: form.admin_password || null,
    })

    showForm.value = false
    Object.keys(form).forEach((key) => { form[key] = '' })
    success.value = `${data.name} created.`
    await load()

    const created = rows.value.find((company) => company.id === data.id)
    if (created) auth.selectCompany(created)
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function select(company) {
  auth.selectCompany(company)
  await router.push('/')
}

async function sendTestMail() {
  busy.value = true
  error.value = ''
  success.value = ''

  try {
    const { data } = await http.post('/admin/mail/test')
    success.value = data.message
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    busy.value = false
  }
}

async function removeCompany(company) {
  const typed = window.prompt(
    `Permanent deletion removes all products, stores, deliveries, stock history and uploaded files for this company.\n\nType the company name exactly to continue:\n${company.name}`,
  )

  if (typed !== company.name) return

  error.value = ''
  success.value = ''

  try {
    await http.delete(`/admin/companies/${company.id}`)

    if (String(auth.activeCompanyId) === String(company.id)) {
      auth.clearCompanySelection()
    }

    success.value = `${company.name} permanently deleted.`
    await load()
    await auth.ensureCompanySelected()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-title">
      <div>
        <h1>Companies</h1>
        <p>
          Approve registrations, create companies, test email, and permanently remove obsolete companies.
        </p>
      </div>
      <div class="actions">
        <button :disabled="busy" @click="sendTestMail">
          {{ busy ? 'Sending…' : 'Send test email' }}
        </button>
        <button class="primary" @click="showForm = !showForm">
          {{ showForm ? 'Close' : 'Add company' }}
        </button>
      </div>
    </div>

    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <form v-if="showForm" class="panel form-grid" @submit.prevent="create">
      <label>Company name<input v-model="form.name" required /></label>
      <label>Registration number<input v-model="form.registration_number" /></label>
      <label>Company email<input v-model="form.email" type="email" required /></label>
      <label>Phone<input v-model="form.phone" /></label>
      <label class="full">Address<textarea v-model="form.address"></textarea></label>
      <label>Administrator name<input v-model="form.admin_name" required /></label>
      <label>
        Administrator email
        <input v-model="form.admin_email" type="email" required />
        <small>An existing email will be attached to this company.</small>
      </label>
      <label>
        Temporary password
        <input v-model="form.admin_password" type="password" minlength="8" />
        <small>Required only for a completely new email.</small>
      </label>
      <div class="form-actions"><button class="primary">Create company</button></div>
    </form>

    <section class="panel">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Company</th><th>Status</th><th>Users</th><th>Products</th><th>Stores</th><th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="company in rows"
              :key="company.id"
              :class="{ 'selected-row': String(company.id) === String(auth.activeCompanyId) }"
            >
              <td><strong>{{ company.name }}</strong><small>{{ company.email }}</small></td>
              <td><StatusBadge :status="company.status" /></td>
              <td>{{ company.users_count }}</td>
              <td>{{ company.products_count }}</td>
              <td>{{ company.customers_count }}</td>
              <td class="actions">
                <button v-if="company.status === 'pending'" class="primary" @click="approve(company)">Approve</button>
                <button v-if="company.status === 'active'" @click="select(company)">
                  {{ String(company.id) === String(auth.activeCompanyId) ? 'Currently open' : 'Work in company' }}
                </button>
                <button v-if="company.status === 'active'" @click="setStatus(company.id, 'suspended')">Suspend</button>
                <button v-else-if="company.status === 'suspended'" @click="setStatus(company.id, 'active')">Activate</button>
                <button class="danger" @click="removeCompany(company)">Delete permanently</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
