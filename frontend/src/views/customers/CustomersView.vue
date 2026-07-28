<script setup>
import { onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'
import { formatQuantity } from '../../utils/format'

const rows = ref([])
const error = ref('')
const success = ref('')
const editing = ref(null)
const form = reactive({ code: '', name: '', contact_person: '', email: '', phone: '', address: '', active: true })

async function load() {
  try {
    rows.value = (await http.get('/customers', { params: { per_page: 300 } })).data.data
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

function reset() {
  editing.value = null
  Object.assign(form, { code: '', name: '', contact_person: '', email: '', phone: '', address: '', active: true })
}

function edit(store) {
  editing.value = store.id
  Object.assign(form, store)
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

async function save() {
  error.value = ''
  success.value = ''
  try {
    if (editing.value) {
      await http.patch(`/customers/${editing.value}`, form)
      success.value = 'Store updated.'
    } else {
      await http.post('/customers', form)
      success.value = 'Store added.'
    }
    reset()
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function removeStore(store) {
  const confirmed = window.confirm(
    `Delete ${store.name}?

A store with stock or delivery history cannot be deleted; disable it instead.`,
  )
  if (!confirmed) return

  error.value = ''
  success.value = ''

  try {
    await http.delete(`/customers/${store.id}`)
    success.value = `${store.name} deleted.`
    if (editing.value === store.id) reset()
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

function totalDelivered(store) {
  return (store.location?.balances || []).reduce((sum, balance) => sum + Number(balance.quantity), 0)
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-title"><div><h1>Stores</h1><p>Delivery destinations, contacts, and delivered stock.</p></div></div>
    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <div class="grid-2 uneven">
      <form class="panel" @submit.prevent="save">
        <h2>{{ editing ? 'Edit store' : 'Add store' }}</h2>
        <div class="form-grid">
          <label>Store code<input v-model.trim="form.code" required placeholder="STORE-001" /></label>
          <label>Store name<input v-model.trim="form.name" required /></label>
          <label>Contact person<input v-model="form.contact_person" /></label>
          <label>Phone<input v-model="form.phone" /></label>
          <label class="full">Email<input v-model="form.email" type="email" /></label>
          <label class="full">Delivery address<textarea v-model="form.address"></textarea></label>
        </div>
        <label class="checkbox"><input v-model="form.active" type="checkbox" /> Active store</label>
        <div class="form-actions"><button v-if="editing" type="button" @click="reset">Cancel</button><button class="primary">{{ editing ? 'Save changes' : 'Add store' }}</button></div>
      </form>

      <section class="panel">
        <div class="panel-heading"><div><h2>Store list</h2><p>Delivered stock is the total currently recorded at the store location.</p></div></div>
        <div v-if="!rows.length" class="empty">No stores yet.</div>
        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>Store</th><th>Contact</th><th>Delivered stock</th><th></th></tr></thead>
            <tbody>
              <tr v-for="store in rows" :key="store.id">
                <td><strong>{{ store.name }}</strong><small>{{ store.code }} · {{ store.address || 'No address' }}</small></td>
                <td>{{ store.contact_person || '—' }}<small>{{ store.phone || store.email }}</small></td>
                <td class="quantity-cell">{{ formatQuantity(totalDelivered(store)) }}</td>
                <td class="actions"><button @click="edit(store)">Edit</button><button class="danger" @click="removeStore(store)">Delete</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
</template>
