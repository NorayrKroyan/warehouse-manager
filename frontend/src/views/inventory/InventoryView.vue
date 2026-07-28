<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import { useAuthStore } from '../../stores/auth'
import AlertMessage from '../../components/AlertMessage.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { formatQuantity, locationTypeLabel, packageLabel } from '../../utils/format'

const auth = useAuthStore()
const balances = ref([])
const movements = ref([])
const products = ref([])
const locations = ref([])
const error = ref('')
const success = ref('')
const tab = ref('stock')
const stockFilter = ref('warehouse')

const receiveForm = reactive({ product_id: '', quantity: 1, direction: 'in', notes: '' })
const storeSaleForm = reactive({ product_id: '', destination_location_id: '', quantity: 1, notes: '' })
const advancedAdjustment = reactive({ product_id: '', location_id: '', quantity: 1, direction: 'in', notes: '' })
const advancedTransfer = reactive({ product_id: '', source_location_id: '', destination_location_id: '', quantity: 1, notes: '' })

const mainWarehouse = computed(() => locations.value.find((location) => location.type === 'warehouse' && location.is_main))
const storeLocations = computed(() => locations.value.filter((location) => location.type === 'customer'))

const filteredBalances = computed(() => {
  if (!auth.canManage) return balances.value
  if (stockFilter.value === 'all') return balances.value
  if (stockFilter.value === 'warehouse') return balances.value.filter((balance) => balance.location?.is_main)
  if (stockFilter.value === 'store') return balances.value.filter((balance) => balance.location?.type === 'customer')
  if (stockFilter.value === 'driver') return balances.value.filter((balance) => balance.location?.type === 'driver')
  return balances.value
})

const totals = computed(() => ({
  warehouse: balances.value.filter((balance) => balance.location?.is_main).reduce((sum, balance) => sum + Number(balance.quantity), 0),
  driver: balances.value.filter((balance) => balance.location?.type === 'driver').reduce((sum, balance) => sum + Number(balance.quantity), 0),
  store: balances.value.filter((balance) => balance.location?.type === 'customer').reduce((sum, balance) => sum + Number(balance.quantity), 0),
}))

const pageTitle = computed(() => {
  if (auth.isDriver) return 'My vehicle stock'
  if (auth.isStoreUser) return 'My store stock'
  return 'Warehouse stock'
})

const pageSubtitle = computed(() => {
  if (auth.isDriver) return 'Products currently loaded in your assigned vehicle.'
  if (auth.isStoreUser) return 'Products delivered to your store.'
  return 'Receive stock into the main warehouse and see where every product is located.'
})

async function load() {
  error.value = ''
  try {
    const requests = [
      http.get('/inventory/balances', { params: { per_page: 500 } }),
      http.get('/inventory/movements', { params: { per_page: 150 } }),
    ]

    if (auth.canManage) {
      requests.push(
        http.get('/products', { params: { per_page: 500 } }),
        http.get('/locations'),
      )
    }

    const result = await Promise.all(requests)
    balances.value = result[0].data.data
    movements.value = result[1].data.data

    if (auth.canManage) {
      products.value = result[2].data.data.filter((product) => product.active)
      locations.value = result[3].data.filter((location) => location.active)
    }
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function receiveStock() {
  error.value = ''
  success.value = ''
  try {
    await http.post('/inventory/adjust', receiveForm)
    success.value = 'Stock was added to the main warehouse.'
    Object.assign(receiveForm, { product_id: '', quantity: 1, direction: 'in', notes: '' })
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function recordStoreSale() {
  error.value = ''
  success.value = ''
  try {
    await http.post('/inventory/transfer', storeSaleForm)
    success.value = 'The sale was recorded and included in Sales Reports.'
    Object.assign(storeSaleForm, { product_id: '', destination_location_id: '', quantity: 1, notes: '' })
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function postAdvancedAdjustment() {
  error.value = ''
  success.value = ''
  try {
    await http.post('/inventory/advanced-adjust', advancedAdjustment)
    success.value = 'Advanced stock correction was posted.'
    Object.assign(advancedAdjustment, { product_id: '', location_id: '', quantity: 1, direction: 'in', notes: '' })
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function postAdvancedTransfer() {
  error.value = ''
  success.value = ''
  try {
    await http.post('/inventory/advanced-transfer', advancedTransfer)
    success.value = 'Advanced transfer was completed.'
    Object.assign(advancedTransfer, { product_id: '', source_location_id: '', destination_location_id: '', quantity: 1, notes: '' })
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

function productDescription(product) {
  const pack = packageLabel(product)
  return pack ? `${product.sku} — ${product.name} (${pack})` : `${product.sku} — ${product.name}`
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-title">
      <div>
        <h1>{{ pageTitle }}</h1>
        <p>{{ pageSubtitle }}</p>
      </div>
      <div class="tabs">
        <button :class="{ active: tab === 'stock' }" @click="tab = 'stock'">Current stock</button>
        <button :class="{ active: tab === 'history' }" @click="tab = 'history'">Movement history</button>
      </div>
    </div>

    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <template v-if="tab === 'stock'">
      <div v-if="auth.canManage" class="cards inventory-cards">
        <article>
          <small>Main warehouse</small>
          <strong>{{ formatQuantity(totals.warehouse) }}</strong>
          <span>Available for deliveries</span>
        </article>
        <article>
          <small>In driver vehicles</small>
          <strong>{{ formatQuantity(totals.driver) }}</strong>
          <span>Loaded and not yet delivered</span>
        </article>
        <article>
          <small>Delivered to stores</small>
          <strong>{{ formatQuantity(totals.store) }}</strong>
          <span>Confirmed sold quantities</span>
        </article>
      </div>

      <div v-if="auth.canManage" class="grid-2 daily-actions">
        <form class="panel" @submit.prevent="receiveStock">
          <div class="action-heading">
            <span class="action-number">1</span>
            <div>
              <h2>Receive stock</h2>
              <p>Add newly produced or purchased products to the main warehouse.</p>
            </div>
          </div>

          <label>
            Product
            <select v-model="receiveForm.product_id" required>
              <option value="">Choose product</option>
              <option v-for="product in products" :key="product.id" :value="product.id">
                {{ productDescription(product) }}
              </option>
            </select>
          </label>

          <label>
            Quantity received
            <input v-model.number="receiveForm.quantity" type="number" min="0.001" step="0.001" required />
          </label>

          <label>
            Reference or note
            <input v-model="receiveForm.notes" placeholder="Production batch, supplier invoice, opening balance…" />
          </label>

          <button class="primary">Add to main warehouse</button>
        </form>

        <form class="panel" @submit.prevent="recordStoreSale">
          <div class="action-heading">
            <span class="action-number">2</span>
            <div>
              <h2>Record a direct store sale</h2>
              <p>Use this only when stock goes directly from the main warehouse to a store without a driver workflow.</p>
            </div>
          </div>

          <label>
            Product
            <select v-model="storeSaleForm.product_id" required>
              <option value="">Choose product</option>
              <option v-for="product in products" :key="product.id" :value="product.id">
                {{ productDescription(product) }}
              </option>
            </select>
          </label>

          <label>
            Store
            <select v-model="storeSaleForm.destination_location_id" required>
              <option value="">Choose store</option>
              <option v-for="location in storeLocations" :key="location.id" :value="location.id">
                {{ location.name }}
              </option>
            </select>
          </label>

          <label>
            Quantity sold
            <input v-model.number="storeSaleForm.quantity" type="number" min="0.001" step="0.001" required />
          </label>

          <label>
            Invoice or note
            <input v-model="storeSaleForm.notes" placeholder="Invoice number or explanation" />
          </label>

          <button class="primary">Record sale</button>
        </form>
      </div>

      <section class="panel">
        <div class="panel-heading stock-heading">
          <div>
            <h2>Current quantities</h2>
            <p v-if="auth.canManage">Select a simple view of the stock locations.</p>
            <p v-else>Only stock assigned to your account is shown.</p>
          </div>

          <div v-if="auth.canManage" class="segmented-filter">
            <button :class="{ active: stockFilter === 'warehouse' }" @click="stockFilter = 'warehouse'">Main warehouse</button>
            <button :class="{ active: stockFilter === 'driver' }" @click="stockFilter = 'driver'">Vehicles</button>
            <button :class="{ active: stockFilter === 'store' }" @click="stockFilter = 'store'">Stores</button>
            <button :class="{ active: stockFilter === 'all' }" @click="stockFilter = 'all'">All</button>
          </div>
        </div>

        <div v-if="!filteredBalances.length" class="empty">No stock is recorded in this section.</div>

        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>Location</th><th>Product</th><th>Package</th><th>Quantity</th></tr></thead>
            <tbody>
              <tr v-for="balance in filteredBalances" :key="balance.id">
                <td>
                  <strong>{{ balance.location?.name }}</strong>
                  <small>{{ locationTypeLabel(balance.location?.type) }}</small>
                </td>
                <td>
                  <strong>{{ balance.product?.name }}</strong>
                  <small>{{ balance.product?.sku }}</small>
                </td>
                <td>{{ packageLabel(balance.product) || '—' }}</td>
                <td class="quantity-cell">{{ formatQuantity(balance.quantity, balance.product?.unit) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <details v-if="auth.canUseAdvanced" class="advanced-box">
        <summary>Advanced stock controls</summary>
        <p class="advanced-warning">
          Use these controls only for corrections, returns, or exceptional transfers. Normal work should use Receive Stock or Sales Deliveries.
        </p>

        <div class="grid-2">
          <form class="panel inner-panel" @submit.prevent="postAdvancedAdjustment">
            <h2>Correct any location</h2>
            <label>Product<select v-model="advancedAdjustment.product_id" required><option value="">Choose product</option><option v-for="product in products" :key="product.id" :value="product.id">{{ productDescription(product) }}</option></select></label>
            <label>Location<select v-model="advancedAdjustment.location_id" required><option value="">Choose location</option><option v-for="location in locations" :key="location.id" :value="location.id">{{ location.name }} — {{ locationTypeLabel(location.type) }}</option></select></label>
            <div class="form-grid">
              <label>Action<select v-model="advancedAdjustment.direction"><option value="in">Add quantity</option><option value="out">Remove quantity</option></select></label>
              <label>Quantity<input v-model.number="advancedAdjustment.quantity" type="number" min="0.001" step="0.001" required /></label>
            </div>
            <label>Required reason<input v-model="advancedAdjustment.notes" required placeholder="Explain why this correction is needed" /></label>
            <button>Post correction</button>
          </form>

          <form class="panel inner-panel" @submit.prevent="postAdvancedTransfer">
            <h2>Transfer between any locations</h2>
            <label>Product<select v-model="advancedTransfer.product_id" required><option value="">Choose product</option><option v-for="product in products" :key="product.id" :value="product.id">{{ productDescription(product) }}</option></select></label>
            <div class="form-grid">
              <label>From<select v-model="advancedTransfer.source_location_id" required><option value="">Choose source</option><option v-for="location in locations" :key="location.id" :value="location.id">{{ location.name }}</option></select></label>
              <label>To<select v-model="advancedTransfer.destination_location_id" required><option value="">Choose destination</option><option v-for="location in locations" :key="location.id" :value="location.id">{{ location.name }}</option></select></label>
            </div>
            <label>Quantity<input v-model.number="advancedTransfer.quantity" type="number" min="0.001" step="0.001" required /></label>
            <label>Required reason<input v-model="advancedTransfer.notes" required placeholder="Explain why a non-standard transfer is needed" /></label>
            <button>Transfer stock</button>
          </form>
        </div>
      </details>
    </template>

    <section v-else class="panel">
      <div class="panel-heading">
        <div>
          <h2>Movement history</h2>
          <p>Every stock change is recorded and cannot be silently overwritten.</p>
        </div>
      </div>

      <div v-if="!movements.length" class="empty">No stock movements yet.</div>

      <div v-else class="table-wrap">
        <table>
          <thead><tr><th>Date</th><th>Product</th><th>From</th><th>To</th><th>Quantity</th><th>Reason</th><th>User</th></tr></thead>
          <tbody>
            <tr v-for="movement in movements" :key="movement.id">
              <td>{{ new Date(movement.moved_at).toLocaleString() }}</td>
              <td>{{ movement.product?.sku }} — {{ movement.product?.name }}</td>
              <td>{{ movement.source?.name || 'Outside the system' }}</td>
              <td>{{ movement.destination?.name || 'Outside the system' }}</td>
              <td class="quantity-cell">{{ formatQuantity(movement.quantity, movement.product?.unit) }}</td>
              <td><StatusBadge :status="movement.type" /><small>{{ movement.notes }}</small></td>
              <td>{{ movement.creator?.name }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
