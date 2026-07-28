<script setup>
import { onMounted, reactive, ref } from 'vue'
import http, { errorMessage } from '../../api/http'
import AlertMessage from '../../components/AlertMessage.vue'
import { locationTypeLabel } from '../../utils/format'

const rows = ref([])
const error = ref('')
const success = ref('')
const form = reactive({ code: '', name: '', type: 'warehouse', is_main: false, active: true })

async function load() {
  try {
    rows.value = (await http.get('/locations')).data
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function save() {
  error.value = ''
  success.value = ''
  try {
    await http.post('/locations', form)
    Object.assign(form, { code: '', name: '', type: 'warehouse', is_main: false, active: true })
    success.value = 'Warehouse added.'
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function removeLocation(location) {
  const confirmed = window.confirm(
    `Delete ${location.name}?

Only an unused non-main warehouse can be deleted.`,
  )
  if (!confirmed) return

  error.value = ''
  success.value = ''

  try {
    await http.delete(`/locations/${location.id}`)
    success.value = `${location.name} deleted.`
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-title"><div><h1>Warehouses & locations</h1><p>Advanced setup. Daily users do not need this page.</p></div></div>
    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <div class="notice-box">
      Normal deliveries always start from the location marked <strong>Main warehouse</strong>. Driver vehicle and store locations are created automatically.
    </div>

    <div class="grid-2 uneven">
      <form class="panel" @submit.prevent="save">
        <h2>Add another warehouse</h2>
        <label>Warehouse code<input v-model.trim="form.code" required /></label>
        <label>Warehouse name<input v-model.trim="form.name" required /></label>
        <label class="checkbox"><input v-model="form.is_main" type="checkbox" /> Make this the main warehouse</label>
        <button class="primary">Add warehouse</button>
      </form>

      <section class="panel">
        <h2>System locations</h2>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Location</th><th>Type</th><th>Owner</th><th></th></tr></thead>
            <tbody>
              <tr v-for="location in rows" :key="location.id">
                <td><strong>{{ location.name }}</strong><small>{{ location.code }}<template v-if="location.is_main"> · Main warehouse</template></small></td>
                <td>{{ locationTypeLabel(location.type) }}</td>
                <td>{{ location.user?.name || location.customer?.name || 'Company' }}</td>
                <td><button v-if="location.type === 'warehouse' && !location.is_main" class="danger" @click="removeLocation(location)">Delete</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
</template>
