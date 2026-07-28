import { createRouter, createWebHistory } from 'vue-router'
import LoginView from '../views/auth/LoginView.vue'
import RegisterView from '../views/auth/RegisterView.vue'
import AppLayout from '../layouts/AppLayout.vue'
import DashboardView from '../views/DashboardView.vue'
import ProductsView from '../views/products/ProductsView.vue'
import CustomersView from '../views/customers/CustomersView.vue'
import InventoryView from '../views/inventory/InventoryView.vue'
import LocationsView from '../views/locations/LocationsView.vue'
import UsersView from '../views/users/UsersView.vue'
import DeliveriesView from '../views/deliveries/DeliveriesView.vue'
import DeliveryDetailView from '../views/deliveries/DeliveryDetailView.vue'
import ReportsView from '../views/reports/ReportsView.vue'
import CompaniesView from '../views/admin/CompaniesView.vue'

const routes = [
  { path: '/login', component: LoginView, meta: { guest: true } },
  { path: '/register', component: RegisterView, meta: { guest: true } },
  {
    path: '/',
    component: AppLayout,
    meta: { auth: true },
    children: [
      { path: '', name: 'dashboard', component: DashboardView },
      { path: 'products', component: ProductsView, meta: { manage: true } },
      { path: 'customers', component: CustomersView, meta: { manage: true } },
      { path: 'inventory', component: InventoryView },
      { path: 'reports', component: ReportsView, meta: { manage: true } },
      { path: 'locations', component: LocationsView, meta: { admin: true } },
      { path: 'users', component: UsersView, meta: { manage: true } },
      { path: 'deliveries', component: DeliveriesView },
      { path: 'deliveries/:id', component: DeliveryDetailView },
      { path: 'admin/companies', component: CompaniesView, meta: { super: true } },
    ],
  },
]

const router = createRouter({ history: createWebHistory(import.meta.env.BASE_URL), routes })

router.beforeEach((to) => {
  const token = localStorage.getItem('token')
  const user = JSON.parse(localStorage.getItem('user') || 'null')

  if (to.meta.auth && !token) return '/login'
  if (to.meta.guest && token) return '/'
  if (to.meta.super && user?.role !== 'super_admin') return '/'
  if (to.meta.admin && !['super_admin', 'company_admin'].includes(user?.role)) return '/'
  if (to.meta.manage && !['super_admin', 'company_admin', 'warehouse_manager'].includes(user?.role)) return '/'
})

export default router
