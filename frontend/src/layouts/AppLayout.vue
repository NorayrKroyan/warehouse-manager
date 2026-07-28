<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { roleLabel } from '../utils/format'

const auth = useAuthStore()
const router = useRouter()
const open = ref(false)
const changingCompany = ref(false)
const companyReady = ref(false)

const companyLabel = computed(() =>
  auth.activeCompanyName || auth.user?.company?.name || 'Choose a company',
)

const showCompanySelector = computed(() =>
  auth.isSuperAdmin || auth.companies.length > 1,
)

const mainLinks = computed(() => {
  if (auth.isDriver) {
    return [
      { to: '/', label: 'My day', icon: '⌂' },
      { to: '/deliveries', label: 'My deliveries', icon: '↗' },
      { to: '/inventory', label: 'My vehicle stock', icon: '▣' },
    ]
  }

  if (auth.isStoreUser) {
    return [
      { to: '/', label: 'Overview', icon: '⌂' },
      { to: '/inventory', label: 'My store stock', icon: '▣' },
      { to: '/deliveries', label: 'Delivery history', icon: '↗' },
    ]
  }

  return [
    { to: '/', label: 'Overview', icon: '⌂' },
    { to: '/deliveries', label: 'Sales deliveries', icon: '↗' },
    { to: '/inventory', label: 'Warehouse stock', icon: '▣' },
    { to: '/reports', label: 'Sales reports', icon: '▤' },
    { to: '/customers', label: 'Stores', icon: '□' },
    { to: '/products', label: 'Products', icon: '◇' },
    { to: '/users', label: 'Team & drivers', icon: '◉' },
  ]
})

async function changeCompany(event) {
  const company = auth.companies.find(
    (row) => String(row.id) === String(event.target.value),
  )

  if (!company) return

  changingCompany.value = true

  try {
    await auth.switchCompany(company)
    await router.push('/')
  } finally {
    changingCompany.value = false
  }
}

async function logout() {
  await auth.logout()
  router.push('/login')
}

onMounted(async () => {
  try {
    await auth.ensureCompanySelected()

    if (auth.activeCompanyId) {
      await auth.fetchMe()
    }
  } finally {
    companyReady.value = true
  }
})
</script>

<template>
  <div class="shell">
    <aside :class="{ open }">
      <div class="brand">
        <span class="brand-mark">UI</span>
        <div>
          <strong>Universal Inventory</strong>
          <small>{{ companyLabel }}</small>
        </div>
      </div>

      <label v-if="showCompanySelector" class="company-switcher">
        Working company
        <select
          :value="auth.activeCompanyId"
          :disabled="changingCompany"
          @change="changeCompany"
        >
          <option value="" disabled>Choose company</option>
          <option
            v-for="company in auth.companies"
            :key="company.id"
            :value="company.id"
          >
            {{ company.name }}
          </option>
        </select>
      </label>

      <nav>
        <RouterLink
          v-for="link in mainLinks"
          :key="link.to"
          :to="link.to"
          @click="open = false"
        >
          <span class="nav-icon">{{ link.icon }}</span>
          {{ link.label }}
        </RouterLink>
      </nav>

      <details v-if="auth.canUseAdvanced" class="sidebar-advanced">
        <summary>Advanced settings</summary>
        <RouterLink to="/locations" @click="open = false">
          Warehouses & locations
        </RouterLink>
        <RouterLink
          v-if="auth.isSuperAdmin"
          to="/admin/companies"
          @click="open = false"
        >
          Companies
        </RouterLink>
      </details>

      <div class="sidebar-footer">
        <small>{{ auth.user?.name }}</small>
        <span>{{ roleLabel(auth.user?.role) }}</span>
        <button class="link-button" @click="logout">Sign out</button>
      </div>
    </aside>

    <main>
      <header>
        <button class="menu" @click="open = !open">☰</button>
        <div>
          <strong>{{ auth.user?.name }}</strong>
          <small>{{ auth.user?.email }}</small>
        </div>
      </header>

      <section class="page">
        <div
          v-if="companyReady && !auth.activeCompanyId"
          class="notice-box"
        >
          No active company is available for this account.
          <RouterLink v-if="auth.isSuperAdmin" to="/admin/companies">
            Open Companies
          </RouterLink>
        </div>
        <RouterView v-else-if="companyReady" :key="`${auth.activeCompanyId}-${auth.user?.role}`" />
      </section>
    </main>
  </div>
</template>
