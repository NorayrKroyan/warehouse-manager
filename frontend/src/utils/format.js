export function formatQuantity(value, unit = '') {
  const number = Number(value ?? 0)
  const formatted = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: Number.isInteger(number) ? 0 : 0,
    maximumFractionDigits: 3,
  }).format(number)

  return `${formatted}${unit ? ` ${unit}` : ''}`
}

export function packageLabel(product) {
  if (product?.package_size === null || product?.package_size === undefined || product?.package_size === '') {
    return ''
  }

  return `${formatQuantity(product.package_size)} ${product.package_unit || ''}`.trim()
}

export function locationTypeLabel(type) {
  return {
    warehouse: 'Warehouse',
    driver: 'Driver vehicle',
    customer: 'Store',
  }[type] || type || 'Location'
}

export function roleLabel(role) {
  return {
    super_admin: 'Platform administrator',
    company_admin: 'Company administrator',
    warehouse_manager: 'Warehouse manager',
    driver: 'Driver',
    customer_user: 'Store user',
  }[role] || String(role || '').replaceAll('_', ' ')
}
