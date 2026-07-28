<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import { useAuthStore } from '../../stores/auth'
import AlertMessage from '../../components/AlertMessage.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { formatQuantity, packageLabel } from '../../utils/format'

const auth = useAuthStore()
const rows = ref([])
const stores = ref([])
const drivers = ref([])
const products = ref([])
const error = ref('')
const success = ref('')
const showForm = ref(false)
const statusFilter = ref('')

const form = reactive({
  business_customer_id: '',
  driver_id: '',
  planned_at: '',
  notes: '',
  items: [{ product_id: '', quantity: 1, notes: '' }],
})

const title = computed(() => auth.isDriver ? 'My deliveries' : auth.isStoreUser ? 'Delivery history' : 'Sales deliveries')
const subtitle = computed(() => {
  if (auth.isDriver) return 'Load, start, and confirm your assigned store deliveries.'
  if (auth.isStoreUser) return 'Deliveries sent to your store and their attached invoices.'
  return 'Create a delivery from the main warehouse, assign a driver, and confirm the sale.'
})

async function load() {
  error.value = ''
  try {
    const response = await http.get('/deliveries', { params: { status: statusFilter.value || undefined, per_page: 100 } })
    rows.value = response.data.data

    if (auth.canManage && !stores.value.length) {
      const [storesResponse, usersResponse, productsResponse] = await Promise.all([
        http.get('/customers', { params: { per_page: 500 } }),
        http.get('/users', { params: { role: 'driver', per_page: 500 } }),
        http.get('/products', { params: { per_page: 500 } }),
      ])
      stores.value = storesResponse.data.data.filter((store) => store.active)
      drivers.value = usersResponse.data.data.filter((driver) => driver.status === 'active')
      products.value = productsResponse.data.data.filter((product) => product.active)
    }
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

function addItem() {
  form.items.push({ product_id: '', quantity: 1, notes: '' })
}

function removeItem(index) {
  if (form.items.length > 1) form.items.splice(index, 1)
}

function resetForm() {
  Object.assign(form, {
    business_customer_id: '', driver_id: '', planned_at: '', notes: '',
    items: [{ product_id: '', quantity: 1, notes: '' }],
  })
}

async function create() {
  error.value = ''
  success.value = ''
  try {
    await http.post('/deliveries', form)
    resetForm()
    showForm.value = false
    success.value = 'Delivery created. The next step is to load the driver vehicle.'
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

function totalQuantity(delivery) {
  return (delivery.items || []).reduce((sum, item) => sum + Number(item.quantity), 0)
}

function productLabel(product) {
  const pack = packageLabel(product)
  return `${product.sku} — ${product.name}${pack ? ` (${pack})` : ''}`
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-title">
      <div><h1>{{ title }}</h1><p>{{ subtitle }}</p></div>
      <button v-if="auth.canManage" class="primary" @click="showForm = !showForm">{{ showForm ? 'Close form' : 'New delivery' }}</button>
    </div>

    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <form v-if="showForm" class="panel delivery-form" @submit.prevent="create">
      <div class="panel-heading">
        <div><h2>Create sales delivery</h2><p>The source is automatically fixed to the Main Warehouse.</p></div>
      </div>

      <div class="form-grid">
        <label>
          Store
          <select v-model="form.business_customer_id" required>
            <option value="">Choose store</option>
            <option v-for="store in stores" :key="store.id" :value="store.id">{{ store.code }} — {{ store.name }}</option>
          </select>
        </label>
        <label>
          Driver
          <select v-model="form.driver_id" required>
            <option value="">Choose driver</option>
            <option v-for="driver in drivers" :key="driver.id" :value="driver.id">{{ driver.name }}</option>
          </select>
        </label>
        <label>Planned date and time<input v-model="form.planned_at" type="datetime-local" /></label>
        <label>Delivery note<input v-model="form.notes" placeholder="Optional instruction" /></label>
      </div>

      <h3>Products and invoice quantities</h3>
      <p class="section-help">Enter the quantities shown on the paper invoice. Stock is removed only when the vehicle is loaded.</p>

      <div v-for="(item, index) in form.items" :key="index" class="item-row">
        <select v-model="item.product_id" required>
          <option value="">Choose product</option>
          <option v-for="product in products" :key="product.id" :value="product.id">{{ productLabel(product) }}</option>
        </select>
        <input v-model.number="item.quantity" type="number" min="0.001" step="0.001" required placeholder="Quantity" />
        <input v-model="item.notes" placeholder="Optional line note" />
        <button type="button" class="danger" @click="removeItem(index)">Remove</button>
      </div>

      <div class="form-actions"><button type="button" @click="addItem">Add product line</button><button class="primary">Create delivery</button></div>
    </form>

    <section class="panel">
      <div class="panel-heading delivery-list-heading">
        <div><h2>Deliveries</h2><p>Open a row to continue its workflow or view the invoice.</p></div>
        <select v-model="statusFilter" @change="load">
          <option value="">All statuses</option>
          <option value="draft">Draft</option>
          <option value="loaded">Loaded</option>
          <option value="in_transit">In transit</option>
          <option value="delivered">Delivered</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>

      <div v-if="!rows.length" class="empty">No deliveries found.</div>
      <div v-else class="table-wrap">
        <table>
          <thead><tr><th>Delivery</th><th>Store</th><th>Driver</th><th>Planned</th><th>Total quantity</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <tr v-for="delivery in rows" :key="delivery.id">
              <td><strong>{{ delivery.delivery_number }}</strong><small>{{ new Date(delivery.created_at).toLocaleString() }}</small></td>
              <td>{{ delivery.customer?.name }}</td>
              <td>{{ delivery.driver?.name }}</td>
              <td>{{ delivery.planned_at ? new Date(delivery.planned_at).toLocaleString() : 'Not scheduled' }}</td>
              <td class="quantity-cell">{{ formatQuantity(totalQuantity(delivery)) }}</td>
              <td><StatusBadge :status="delivery.status" /></td>
              <td><RouterLink class="button" :to="`/deliveries/${delivery.id}`">Open</RouterLink></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
