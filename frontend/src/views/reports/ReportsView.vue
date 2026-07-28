<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'
import { formatQuantity, packageLabel } from '../../utils/format'

const data = ref(null)
const error = ref('')
const loading = ref(false)

const today = new Date()
const firstDay = new Date(today.getFullYear(), today.getMonth(), 1)
const toDateInput = (date) => date.toISOString().slice(0, 10)

const filters = reactive({
  date_from: toDateInput(firstDay),
  date_to: toDateInput(today),
})

const maximumDaily = computed(() => Math.max(...(data.value?.daily || []).map((row) => Number(row.quantity)), 1))

async function load() {
  loading.value = true
  error.value = ''
  try {
    data.value = (await http.get('/reports/sales', { params: filters })).data
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    loading.value = false
  }
}

function setPeriod(period) {
  const now = new Date()
  if (period === 'today') {
    filters.date_from = toDateInput(now)
    filters.date_to = toDateInput(now)
  }
  if (period === 'month') {
    filters.date_from = toDateInput(new Date(now.getFullYear(), now.getMonth(), 1))
    filters.date_to = toDateInput(now)
  }
  if (period === 'year') {
    filters.date_from = `${now.getFullYear()}-01-01`
    filters.date_to = toDateInput(now)
  }
  load()
}

function csvCell(value) {
  return `"${String(value ?? '').replaceAll('"', '""')}"`
}

function exportCsv() {
  if (!data.value) return

  const lines = [
    ['Sales report', `${filters.date_from} to ${filters.date_to}`],
    [],
    ['Product code', 'Product', 'Package', 'Quantity', 'Unit'],
    ...data.value.products.map((row) => [row.sku, row.name, packageLabel(row), row.quantity, row.unit]),
    [],
    ['Store code', 'Store', 'Quantity delivered'],
    ...data.value.stores.map((row) => [row.code, row.name, row.quantity]),
  ]

  const content = lines.map((line) => line.map(csvCell).join(',')).join('\r\n')
  const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `sales-report-${filters.date_from}-${filters.date_to}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-title">
      <div>
        <h1>Sales reports</h1>
        <p>Confirmed deliveries and direct store sales are counted here as sold quantities.</p>
      </div>
      <button class="primary" :disabled="!data" @click="exportCsv">Download CSV</button>
    </div>

    <AlertMessage :message="error" />

    <section class="panel report-filter">
      <div class="quick-periods">
        <button @click="setPeriod('today')">Today</button>
        <button @click="setPeriod('month')">This month</button>
        <button @click="setPeriod('year')">This year</button>
      </div>
      <form class="date-filter" @submit.prevent="load">
        <label>From<input v-model="filters.date_from" type="date" required /></label>
        <label>To<input v-model="filters.date_to" type="date" required /></label>
        <button class="primary" :disabled="loading">{{ loading ? 'Loading…' : 'Apply' }}</button>
      </form>
    </section>

    <template v-if="data">
      <div class="cards">
        <article><small>Total units sold</small><strong>{{ formatQuantity(data.summary.total_sold) }}</strong></article>
        <article><small>Delivered orders</small><strong>{{ data.summary.delivered_orders }}</strong></article>
        <article><small>Stores served</small><strong>{{ data.summary.stores_served }}</strong></article>
        <article><small>Products sold</small><strong>{{ data.summary.products_sold }}</strong></article>
      </div>

      <div class="grid-2">
        <section class="panel">
          <div class="panel-heading">
            <div><h2>Sold by product</h2><p>Use the product unit to interpret each quantity.</p></div>
          </div>
          <div v-if="!data.products.length" class="empty">No sales in the selected period.</div>
          <div v-else class="table-wrap">
            <table>
              <thead><tr><th>Product</th><th>Package</th><th>Sold</th></tr></thead>
              <tbody>
                <tr v-for="row in data.products" :key="row.product_id">
                  <td><strong>{{ row.name }}</strong><small>{{ row.sku }}</small></td>
                  <td>{{ packageLabel(row) || '—' }}</td>
                  <td class="quantity-cell">{{ formatQuantity(row.quantity, row.unit) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="panel">
          <div class="panel-heading">
            <div><h2>Sold by store</h2><p>Total delivered quantity for each store.</p></div>
          </div>
          <div v-if="!data.stores.length" class="empty">No stores were served in this period.</div>
          <div v-else class="table-wrap">
            <table>
              <thead><tr><th>Store</th><th>Quantity</th></tr></thead>
              <tbody>
                <tr v-for="row in data.stores" :key="row.id">
                  <td><strong>{{ row.name }}</strong><small>{{ row.code }}</small></td>
                  <td class="quantity-cell">{{ formatQuantity(row.quantity) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <section class="panel">
        <div class="panel-heading">
          <div><h2>Daily sold quantity</h2><p>Confirmed sold units by day.</p></div>
        </div>
        <div v-if="!data.daily.length" class="empty">No daily sales data.</div>
        <div v-else class="daily-bars">
          <div v-for="row in data.daily" :key="row.date" class="daily-bar-row">
            <span>{{ new Date(`${row.date}T00:00:00`).toLocaleDateString() }}</span>
            <div><i :style="{ width: `${Math.max((Number(row.quantity) / maximumDaily) * 100, 2)}%` }"></i></div>
            <strong>{{ formatQuantity(row.quantity) }}</strong>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-heading">
          <div><h2>Recent sales records</h2><p>Each row comes from a confirmed delivery or direct store sale.</p></div>
        </div>
        <div v-if="!data.recent_sales.length" class="empty">No sales records.</div>
        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Store</th><th>Product</th><th>Quantity</th><th>Recorded by</th></tr></thead>
            <tbody>
              <tr v-for="sale in data.recent_sales" :key="sale.id">
                <td>{{ new Date(sale.moved_at).toLocaleString() }}</td>
                <td>{{ sale.destination?.name || 'Store' }}</td>
                <td>{{ sale.product?.sku }} — {{ sale.product?.name }}</td>
                <td class="quantity-cell">{{ formatQuantity(sale.quantity, sale.product?.unit) }}</td>
                <td>{{ sale.creator?.name }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
