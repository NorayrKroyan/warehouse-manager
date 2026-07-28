<script setup>
import { computed, onMounted, ref } from 'vue'
import http, { errorMessage } from '../api/http'
import { useAuthStore } from '../stores/auth'
import AlertMessage from '../components/AlertMessage.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { formatQuantity } from '../utils/format'

const auth = useAuthStore()
const data = ref(null)
const error = ref('')

const title = computed(() => {
  if (auth.isDriver) return 'My delivery day'
  if (auth.isStoreUser) return 'My store overview'
  return 'Business overview'
})

const subtitle = computed(() => {
  if (auth.isDriver) return 'Your assigned deliveries and vehicle stock in one place.'
  if (auth.isStoreUser) return 'Delivered products and recent delivery activity for your store.'
  return 'Main warehouse, deliveries, and sold quantities at a glance.'
})

const cards = computed(() => {
  if (!data.value) return []
  const counts = data.value.counts

  if (auth.isDriver) {
    return [
      { label: 'Stock in my vehicle', value: formatQuantity(counts.visible_stock) },
      { label: 'Active deliveries', value: counts.active_deliveries },
      { label: 'Delivered today', value: counts.delivered_today },
      { label: 'Units delivered today', value: formatQuantity(counts.sold_today) },
    ]
  }

  if (auth.isStoreUser) {
    return [
      { label: 'Delivered stock at store', value: formatQuantity(counts.visible_stock) },
      { label: 'Active deliveries', value: counts.active_deliveries },
      { label: 'Received today', value: formatQuantity(counts.sold_today) },
      { label: 'Received this month', value: formatQuantity(counts.sold_this_month) },
    ]
  }

  return [
    { label: 'Main warehouse stock', value: formatQuantity(counts.main_warehouse_stock) },
    { label: 'Sold today', value: formatQuantity(counts.sold_today) },
    { label: 'Sold this month', value: formatQuantity(counts.sold_this_month) },
    { label: 'Active deliveries', value: counts.active_deliveries },
  ]
})

async function load() {
  error.value = ''
  try {
    data.value = (await http.get('/dashboard')).data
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
        <h1>{{ title }}</h1>
        <p>{{ subtitle }}</p>
      </div>
      <RouterLink v-if="auth.canManage" class="button primary" to="/deliveries">Create delivery</RouterLink>
    </div>

    <AlertMessage :message="error" />

    <template v-if="data">
      <div class="cards">
        <article v-for="card in cards" :key="card.label">
          <small>{{ card.label }}</small>
          <strong>{{ card.value }}</strong>
        </article>
      </div>

      <div class="grid-2">
        <section class="panel">
          <div class="panel-heading">
            <div>
              <h2>Deliveries in progress</h2>
              <p>Open a delivery to continue the next step.</p>
            </div>
            <RouterLink to="/deliveries">View all</RouterLink>
          </div>

          <div v-if="!data.upcoming_deliveries.length" class="empty">
            No active deliveries.
          </div>

          <RouterLink
            v-for="delivery in data.upcoming_deliveries"
            :key="delivery.id"
            :to="`/deliveries/${delivery.id}`"
            class="list-row"
          >
            <div>
              <strong>{{ delivery.customer?.name }}</strong>
              <small>{{ delivery.delivery_number }} · {{ delivery.driver?.name }}</small>
            </div>
            <StatusBadge :status="delivery.status" />
          </RouterLink>
        </section>

        <section class="panel">
          <div class="panel-heading">
            <div>
              <h2>Delivery status</h2>
              <p>Current orders grouped by their workflow stage.</p>
            </div>
          </div>

          <div class="status-grid">
            <div v-for="(count, status) in data.delivery_statuses" :key="status">
              <StatusBadge :status="status" />
              <strong>{{ count }}</strong>
            </div>
          </div>
        </section>
      </div>

      <section v-if="auth.canManage && data.low_stock.length" class="panel warning-panel">
        <div class="panel-heading">
          <div>
            <h2>Low stock in main warehouse</h2>
            <p>Products at or below their warning level.</p>
          </div>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Product</th><th>Available</th><th>Warning level</th></tr></thead>
            <tbody>
              <tr v-for="balance in data.low_stock" :key="balance.id">
                <td>{{ balance.product?.sku }} — {{ balance.product?.name }}</td>
                <td>{{ formatQuantity(balance.quantity, balance.product?.unit) }}</td>
                <td>{{ formatQuantity(balance.product?.low_stock_threshold, balance.product?.unit) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="panel">
        <div class="panel-heading">
          <div>
            <h2>{{ auth.isStoreUser ? 'Recent deliveries received' : 'Recent sold quantities' }}</h2>
            <p>Confirmed deliveries are counted as sold in reports.</p>
          </div>
          <RouterLink v-if="auth.canManage" to="/reports">Open report</RouterLink>
        </div>

        <div v-if="!data.recent_sales.length" class="empty">No confirmed sales yet.</div>

        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Product</th><th>Store</th><th>Quantity</th></tr></thead>
            <tbody>
              <tr v-for="sale in data.recent_sales" :key="sale.id">
                <td>{{ new Date(sale.moved_at).toLocaleString() }}</td>
                <td>{{ sale.product?.sku }} — {{ sale.product?.name }}</td>
                <td>{{ sale.destination?.name || 'Store' }}</td>
                <td><strong>{{ formatQuantity(sale.quantity, sale.product?.unit) }}</strong></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
