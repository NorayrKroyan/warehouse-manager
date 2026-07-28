<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'
import { roleLabel } from '../../utils/format'

const rows = ref([])
const stores = ref([])
const error = ref('')
const success = ref('')

const form = reactive({
  name: '',
  email: '',
  phone: '',
  password: '',
  role: 'driver',
  status: 'active',
  business_customer_id: '',
})

const needsStore = computed(() => form.role === 'customer_user')

async function load() {
  error.value = ''

  try {
    const [usersResponse, storesResponse] = await Promise.all([
      http.get('/users', { params: { per_page: 300 } }),
      http.get('/customers', { params: { per_page: 300 } }),
    ])

    rows.value = usersResponse.data.data
    stores.value = storesResponse.data.data.filter((store) => store.active)
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function save() {
  error.value = ''
  success.value = ''

  try {
    await http.post('/users', {
      ...form,
      password: form.password || null,
      business_customer_id: needsStore.value
        ? form.business_customer_id
        : null,
    })

    Object.assign(form, {
      name: '',
      email: '',
      phone: '',
      password: '',
      role: 'driver',
      status: 'active',
      business_customer_id: '',
    })

    success.value = 'Worker added to this company.'
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function toggle(user) {
  error.value = ''

  try {
    await http.patch(`/users/${user.id}`, {
      status: user.status === 'active' ? 'disabled' : 'active',
    })
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function removeUser(user) {
  const confirmed = window.confirm(
    `Remove ${user.name} from this company?

Open deliveries or vehicle stock must be cleared first. Historical records are preserved.`,
  )
  if (!confirmed) return

  error.value = ''
  success.value = ''

  try {
    await http.delete(`/users/${user.id}`)
    success.value = `${user.name} removed from this company.`
    await load()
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
        <h1>Team & drivers</h1>
        <p>
          Add a new worker or reuse an existing email. The same person can work
          in several companies and switch companies after login.
        </p>
      </div>
    </div>

    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <div class="grid-2 uneven">
      <form class="panel" @submit.prevent="save">
        <h2>Add worker to this company</h2>

        <label>
          Full name
          <input v-model.trim="form.name" required />
        </label>

        <label>
          Email
          <input v-model.trim="form.email" type="email" required />
          <small>
            Enter the same email to give an existing worker access to another company.
          </small>
        </label>

        <label>
          Phone
          <input v-model="form.phone" />
        </label>

        <label>
          Temporary password
          <input v-model="form.password" type="password" minlength="8" />
          <small>
            Required only when this email has never been registered before.
          </small>
        </label>

        <label>
          What can this worker do in this company?
          <select v-model="form.role">
            <option value="company_admin">
              Company administrator — full company access
            </option>
            <option value="warehouse_manager">
              Warehouse manager — products, stock, and deliveries
            </option>
            <option value="driver">
              Driver — own deliveries and vehicle stock
            </option>
            <option value="customer_user">
              Store user — own store stock and deliveries
            </option>
          </select>
        </label>

        <label v-if="needsStore">
          Assigned store
          <select v-model="form.business_customer_id" required>
            <option value="">Choose store</option>
            <option
              v-for="store in stores"
              :key="store.id"
              :value="store.id"
            >
              {{ store.code }} — {{ store.name }}
            </option>
          </select>
        </label>

        <button class="primary">Add worker</button>
      </form>

      <section class="panel">
        <div class="panel-heading">
          <div>
            <h2>Workers in this company</h2>
            <p>Drivers receive a separate vehicle stock location per company.</p>
          </div>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Worker</th>
                <th>Access</th>
                <th>Assigned location</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="user in rows" :key="user.membership_id">
                <td>
                  <strong>{{ user.name }}</strong>
                  <small>{{ user.email }}</small>
                </td>
                <td>{{ roleLabel(user.role) }}</td>
                <td>
                  {{ user.driver_location?.name
                    || user.customer?.name
                    || 'Company-wide' }}
                </td>
                <td>
                  <span :class="['badge', user.status]">
                    {{ user.status }}
                  </span>
                </td>
                <td class="actions">
                  <button @click="toggle(user)">
                    {{ user.status === 'active' ? 'Disable' : 'Activate' }}
                  </button>
                  <button class="danger" @click="removeUser(user)">Remove</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
</template>
