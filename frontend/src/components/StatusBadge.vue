<script setup>
import { computed } from 'vue'

const props = defineProps({ status: String })
const label = computed(() => ({
  draft: 'Draft',
  loaded: 'Vehicle loaded',
  in_transit: 'In transit',
  delivered: 'Delivered',
  cancelled: 'Cancelled',
  adjustment_in: 'Stock added',
  adjustment_out: 'Stock removed',
  load: 'Loaded to vehicle',
  delivery: 'Sold / delivered',
  return: 'Returned',
  transfer: 'Internal transfer',
  active: 'Active',
  disabled: 'Disabled',
}[props.status] || String(props.status || '').replaceAll('_', ' ')))
</script>

<template><span :class="['badge', status]">{{ label }}</span></template>
