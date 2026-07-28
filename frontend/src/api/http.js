import axios from 'axios'

const http = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/warehouse-manager/api',
  headers: { Accept: 'application/json' },
})

http.interceptors.request.use((config) => {
  const token = localStorage.getItem('token')
  if (token) config.headers.Authorization = `Bearer ${token}`

  const companyId = localStorage.getItem('active_company_id')

  if (token && companyId) {
    const method = (config.method || 'get').toLowerCase()

    if (['get', 'delete'].includes(method)) {
      config.params = { ...(config.params || {}), company_id: companyId }
    } else if (config.data instanceof FormData) {
      if (!config.data.has('company_id')) config.data.append('company_id', companyId)
    } else {
      config.data = { ...(config.data || {}), company_id: Number(companyId) }
    }
  }

  return config
})

http.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      localStorage.removeItem('token')
      localStorage.removeItem('user')
      localStorage.removeItem('active_company_id')
      localStorage.removeItem('active_company_name')
      window.location = '/warehouse-manager/login'
    }

    return Promise.reject(error)
  },
)

export const errorMessage = (error) =>
  error.response?.data?.message
  || Object.values(error.response?.data?.errors || {})?.flat()?.[0]
  || 'An unexpected error occurred.'

export default http
