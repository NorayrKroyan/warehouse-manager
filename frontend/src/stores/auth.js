import { defineStore } from 'pinia'
import http from '../api/http'

function storedUser() {
  return JSON.parse(localStorage.getItem('user') || 'null')
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: storedUser(),
    token: localStorage.getItem('token'),
    companies: [],
    activeCompanyId: localStorage.getItem('active_company_id') || '',
    activeCompanyName: localStorage.getItem('active_company_name') || '',
  }),

  getters: {
    isAuthenticated: (state) => Boolean(state.token),
    isSuperAdmin: (state) => state.user?.role === 'super_admin',
    isCompanyAdmin: (state) => ['super_admin', 'company_admin'].includes(state.user?.role),
    isDriver: (state) => state.user?.role === 'driver',
    isStoreUser: (state) => state.user?.role === 'customer_user',
    canManage: (state) => ['super_admin', 'company_admin', 'warehouse_manager'].includes(state.user?.role),
    canUseAdvanced: (state) => ['super_admin', 'company_admin'].includes(state.user?.role),
    hasMultipleCompanies: (state) => state.companies.length > 1,
  },

  actions: {
    persistUser() {
      localStorage.setItem('user', JSON.stringify(this.user))
    },

    async login(payload) {
      const { data } = await http.post('/login', payload)

      this.user = data.user
      this.token = data.token
      localStorage.setItem('token', data.token)
      this.persistUser()

      if (data.active_company_id) {
        const membership = data.user.memberships?.find(
          (row) => String(row.company_id) === String(data.active_company_id),
        )

        this.selectCompany(membership?.company || {
          id: data.active_company_id,
          name: data.user.company?.name || 'Company',
        })
      }

      await this.ensureCompanySelected()
    },

    async fetchMe() {
      const { data } = await http.get('/me')
      this.user = data
      this.persistUser()
      this.syncMembershipCompanies()
      return data
    },

    syncMembershipCompanies() {
      if (this.isSuperAdmin) return

      this.companies = (this.user?.memberships || [])
        .filter((membership) =>
          membership.status === 'active'
          && membership.company?.status === 'active')
        .map((membership) => ({
          ...membership.company,
          membership_role: membership.role,
          business_customer_id: membership.business_customer_id,
        }))
    },

    async loadCompanies() {
      if (this.isSuperAdmin) {
        const { data } = await http.get('/admin/companies', { params: { per_page: 200 } })
        this.companies = (data.data || []).filter((company) => company.status === 'active')
      } else {
        this.syncMembershipCompanies()
      }

      return this.companies
    },

    async ensureCompanySelected() {
      if (!this.isSuperAdmin && this.token && !(this.user?.memberships?.length)) {
        await this.fetchMe()
      }

      const companies = await this.loadCompanies()
      const current = companies.find(
        (company) => String(company.id) === String(this.activeCompanyId),
      )
      const selected = current || companies[0] || null

      if (selected) {
        this.selectCompany(selected)

        if (!this.isSuperAdmin
          && String(this.user?.active_company_id) !== String(selected.id)) {
          await this.fetchMe()
        }
      } else {
        this.clearCompanySelection()
      }
    },

    selectCompany(company) {
      this.activeCompanyId = String(company.id)
      this.activeCompanyName = company.name
      localStorage.setItem('active_company_id', this.activeCompanyId)
      localStorage.setItem('active_company_name', this.activeCompanyName)
    },

    clearCompanySelection() {
      this.activeCompanyId = ''
      this.activeCompanyName = ''
      localStorage.removeItem('active_company_id')
      localStorage.removeItem('active_company_name')
    },

    async switchCompany(company) {
      this.selectCompany(company)
      await this.fetchMe()
    },

    async logout() {
      try {
        await http.post('/logout')
      } finally {
        this.user = null
        this.token = null
        this.companies = []
        this.clearCompanySelection()
        localStorage.removeItem('token')
        localStorage.removeItem('user')
      }
    },
  },
})
