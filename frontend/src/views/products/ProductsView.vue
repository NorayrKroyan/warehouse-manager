<script setup>
import { onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'
import { formatQuantity, packageLabel } from '../../utils/format'

const rows = ref([])
const error = ref('')
const success = ref('')
const editing = ref(null)

const inventoryUnits = [
  ['pcs', 'Pieces (pcs)'],
  ['boxes', 'Boxes'],
  ['packs', 'Packs'],
  ['cases', 'Cases'],
  ['bottles', 'Bottles'],
  ['cans', 'Cans'],
  ['cups', 'Cups'],
  ['kg', 'Kilograms (kg)'],
  ['l', 'Litres (L)'],
  ['pallets', 'Pallets'],
]

const form = reactive({
  sku: '',
  name: '',
  description: '',
  unit: 'pcs',
  package_size: '',
  package_unit: 'ml',
  low_stock_threshold: 0,
  track_inventory: true,
  active: true,
})

async function load() {
  error.value = ''
  try {
    rows.value = (await http.get('/products', { params: { per_page: 500 } })).data.data
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

function reset() {
  editing.value = null
  Object.assign(form, {
    sku: '', name: '', description: '', unit: 'pcs', package_size: '', package_unit: 'ml',
    low_stock_threshold: 0, track_inventory: true, active: true,
  })
}

function edit(product) {
  editing.value = product.id
  Object.assign(form, {
    ...product,
    package_size: product.package_size ?? '',
    package_unit: product.package_unit || 'ml',
  })
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

async function save() {
  error.value = ''
  success.value = ''
  try {
    if (editing.value) {
      await http.patch(`/products/${editing.value}`, form)
      success.value = 'Product updated.'
    } else {
      await http.post('/products', form)
      success.value = 'Product added.'
    }
    reset()
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function remove(product) {
  if (!confirm(`Delete ${product.name}? Products with stock or history cannot be deleted.`)) return
  try {
    await http.delete(`/products/${product.id}`)
    success.value = 'Product deleted.'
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
        <h1>Products</h1>
        <p>Define what is sold, how it is packaged, and how inventory is counted.</p>
      </div>
    </div>

    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <div class="grid-2 uneven">
      <form class="panel" @submit.prevent="save">
        <h2>{{ editing ? 'Edit product' : 'Add product' }}</h2>

        <div class="form-grid">
          <label>Product code / SKU<input v-model.trim="form.sku" required placeholder="001" /></label>
          <label>Product name<input v-model.trim="form.name" required placeholder="Duet Gold" /></label>
        </div>

        <div class="form-grid">
          <label>
            Inventory unit
            <select v-model="form.unit" required>
              <option v-for="unit in inventoryUnits" :key="unit[0]" :value="unit[0]">{{ unit[1] }}</option>
            </select>
            <small class="field-help">Example: 11,850 pcs. Do not enter 150 ml here.</small>
          </label>
          <label>
            Low-stock warning
            <input v-model.number="form.low_stock_threshold" type="number" min="0" step="0.001" />
            <small class="field-help">The system warns when main warehouse stock reaches this level.</small>
          </label>
        </div>

        <div class="form-grid">
          <label>Package size<input v-model.number="form.package_size" type="number" min="0" step="0.001" placeholder="150" /></label>
          <label>
            Package measurement
            <select v-model="form.package_unit">
              <option value="ml">ml</option><option value="L">L</option><option value="g">g</option><option value="kg">kg</option><option value="pcs">pcs</option>
            </select>
          </label>
        </div>

        <label>Description<textarea v-model="form.description" placeholder="Optional notes"></textarea></label>
        <label class="checkbox"><input v-model="form.active" type="checkbox" /> Available for new deliveries</label>

        <div class="form-actions">
          <button v-if="editing" type="button" @click="reset">Cancel</button>
          <button class="primary">{{ editing ? 'Save changes' : 'Add product' }}</button>
        </div>
      </form>

      <section class="panel">
        <div class="panel-heading"><div><h2>Product list</h2><p>Package size and stock unit are shown separately.</p></div></div>
        <div v-if="!rows.length" class="empty">No products yet.</div>
        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>Product</th><th>Package</th><th>Counted as</th><th>Warning</th><th></th></tr></thead>
            <tbody>
              <tr v-for="product in rows" :key="product.id">
                <td><strong>{{ product.name }}</strong><small>{{ product.sku }} · {{ product.active ? 'Active' : 'Inactive' }}</small></td>
                <td>{{ packageLabel(product) || '—' }}</td>
                <td><span class="unit-pill">{{ product.unit }}</span></td>
                <td>{{ formatQuantity(product.low_stock_threshold, product.unit) }}</td>
                <td class="actions"><button @click="edit(product)">Edit</button><button class="danger" @click="remove(product)">Delete</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
</template>
