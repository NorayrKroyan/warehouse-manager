<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { errorMessage } from '../../api/http'
import { useAuthStore } from '../../stores/auth'
import AlertMessage from '../../components/AlertMessage.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import { formatQuantity, packageLabel } from '../../utils/format'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const delivery = ref(null)
const error = ref('')
const success = ref('')
const file = ref(null)
const documentType = ref('invoice')
const documentNumber = ref('')
const loading = ref(false)
const documentBusy = ref(false)
const thumbnailUrls = ref({})
const previewDocument = ref(null)
const previewUrl = ref('')
const previewLoading = ref(false)

const isAssignedDriver = computed(() => (
  auth.user?.role === 'driver'
  && Number(delivery.value?.driver_id) === Number(auth.user?.id)
))
const canManageDelivery = computed(() => auth.canManage)
const canStartDelivery = computed(() => (
  delivery.value?.status === 'loaded'
  && (canManageDelivery.value || isAssignedDriver.value)
))
const canConfirmDelivery = computed(() => (
  ['loaded', 'in_transit'].includes(delivery.value?.status)
  && (canManageDelivery.value || isAssignedDriver.value)
))
const hasRequiredDocument = computed(() => Boolean(delivery.value?.documents?.length))
const totalQuantity = computed(() => (
  delivery.value?.items || []
).reduce((sum, item) => sum + Number(item.quantity), 0))

const steps = computed(() => {
  const status = delivery.value?.status
  return [
    { label: 'Delivery created', done: ['draft', 'loaded', 'in_transit', 'delivered'].includes(status), active: status === 'draft' },
    { label: 'Vehicle loaded', done: ['loaded', 'in_transit', 'delivered'].includes(status), active: status === 'loaded' },
    { label: 'On the way', done: ['in_transit', 'delivered'].includes(status), active: status === 'in_transit' },
    { label: 'Delivered and sold', done: status === 'delivered', active: status === 'delivered' },
  ]
})

function revokeBlobUrl(url) {
  if (url) URL.revokeObjectURL(url)
}

function clearThumbnails() {
  Object.values(thumbnailUrls.value).forEach(revokeBlobUrl)
  thumbnailUrls.value = {}
}

function isImage(doc) {
  return doc?.mime_type?.startsWith('image/')
    && !['image/heic', 'image/heif'].includes(doc.mime_type)
}

function isPdf(doc) {
  return doc?.mime_type === 'application/pdf'
    || doc?.original_name?.toLowerCase().endsWith('.pdf')
}

function isText(doc) {
  return doc?.mime_type?.startsWith('text/')
    || /\.(txt|csv)$/i.test(doc?.original_name || '')
}

function isPreviewable(doc) {
  return isImage(doc) || isPdf(doc) || isText(doc)
}

function fileExtension(name = '') {
  const parts = name.split('.')
  return parts.length > 1 ? parts.pop().toUpperCase() : 'FILE'
}

function typeLabel(type = '') {
  return {
    invoice: 'Invoice',
    proof_of_delivery: 'Delivery proof',
    other: 'Other document',
  }[type] || type.replaceAll('_', ' ')
}

function formatFileSize(bytes) {
  const value = Number(bytes || 0)
  if (value < 1024) return `${value} B`
  if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} KB`
  return `${(value / (1024 * 1024)).toFixed(1)} MB`
}

function canDeleteDocument(doc) {
  if (auth.canManage) return true
  return Number(doc.uploaded_by) === Number(auth.user?.id)
    && !['delivered', 'cancelled'].includes(delivery.value?.status)
}

async function fetchDocumentBlob(doc) {
  return http.get(
    `/deliveries/${delivery.value.id}/documents/${doc.id}/preview`,
    { responseType: 'blob' },
  )
}

async function loadThumbnails() {
  clearThumbnails()

  for (const doc of delivery.value?.documents || []) {
    if (!isImage(doc)) continue

    try {
      const response = await fetchDocumentBlob(doc)
      thumbnailUrls.value = {
        ...thumbnailUrls.value,
        [doc.id]: URL.createObjectURL(response.data),
      }
    } catch {
      // The document row remains available for download even when a thumbnail cannot load.
    }
  }
}

async function load() {
  error.value = ''

  try {
    delivery.value = (await http.get(`/deliveries/${route.params.id}`)).data
    await loadThumbnails()
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function action(name) {
  if (name === 'deliver' && !hasRequiredDocument.value) {
    error.value = 'Upload at least one invoice or delivery document before closing the delivery.'
    document.querySelector('.documents-panel')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    return
  }

  loading.value = true
  error.value = ''
  success.value = ''

  try {
    delivery.value = (await http.post(`/deliveries/${delivery.value.id}/${name}`)).data
    const messages = {
      load: 'Vehicle loaded. Stock moved from the main warehouse to the driver vehicle.',
      start: 'Delivery started. The driver can now confirm delivery at the store.',
      deliver: 'Delivery confirmed. The quantities are now recorded as sold.',
      cancel: 'Delivery cancelled. Loaded stock was returned to the main warehouse.',
    }
    success.value = messages[name]
    await loadThumbnails()
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    loading.value = false
  }
}

function chooseFile(event) {
  error.value = ''
  const selected = event.target.files?.[0] || null

  if (selected && selected.size > 20 * 1024 * 1024) {
    error.value = 'The selected document is larger than 20 MB.'
    event.target.value = ''
    file.value = null
    return
  }

  file.value = selected
}

async function upload() {
  if (!file.value) {
    error.value = 'Choose a document before uploading.'
    return
  }

  documentBusy.value = true
  error.value = ''
  success.value = ''

  const data = new FormData()
  data.append('file', file.value)
  data.append('type', documentType.value)
  if (documentNumber.value) data.append('document_number', documentNumber.value)

  try {
    await http.post(`/deliveries/${delivery.value.id}/documents`, data)
    file.value = null
    documentNumber.value = ''
    const fileInput = document.querySelector('#document-file')
    if (fileInput) fileInput.value = ''
    success.value = 'Document uploaded. You can preview it below.'
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    documentBusy.value = false
  }
}

async function openPreview(doc) {
  if (!isPreviewable(doc)) return

  previewLoading.value = true
  error.value = ''
  closePreview()
  previewDocument.value = doc

  try {
    const response = await fetchDocumentBlob(doc)
    previewUrl.value = URL.createObjectURL(response.data)
  } catch (exception) {
    previewDocument.value = null
    error.value = errorMessage(exception)
  } finally {
    previewLoading.value = false
  }
}

function closePreview() {
  revokeBlobUrl(previewUrl.value)
  previewUrl.value = ''
  previewDocument.value = null
}

async function download(doc) {
  try {
    const response = await http.get(
      `/deliveries/${delivery.value.id}/documents/${doc.id}/download`,
      { responseType: 'blob' },
    )
    const url = URL.createObjectURL(response.data)
    const link = document.createElement('a')
    link.href = url
    link.download = doc.original_name
    document.body.appendChild(link)
    link.click()
    link.remove()
    revokeBlobUrl(url)
  } catch (exception) {
    error.value = errorMessage(exception)
  }
}

async function removeDocument(doc) {
  const confirmed = window.confirm(
    `Delete "${doc.original_name}"?\n\nThis removes the file permanently from the delivery.`,
  )
  if (!confirmed) return

  documentBusy.value = true
  error.value = ''
  success.value = ''

  try {
    if (previewDocument.value?.id === doc.id) closePreview()
    await http.delete(`/deliveries/${delivery.value.id}/documents/${doc.id}`)
    success.value = 'Document deleted.'
    await load()
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    documentBusy.value = false
  }
}


async function removeDelivery() {
  const confirmed = window.confirm(
    `Delete draft ${delivery.value.delivery_number}?\n\nThis removes the draft and its uploaded documents permanently.`,
  )
  if (!confirmed) return

  loading.value = true
  error.value = ''

  try {
    await http.delete(`/deliveries/${delivery.value.id}`)
    await router.push('/deliveries')
  } catch (exception) {
    error.value = errorMessage(exception)
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  try {
    await auth.fetchMe()
  } catch {
    // The delivery request below will display any authentication problem.
  }
  await load()
})

onBeforeUnmount(() => {
  clearThumbnails()
  closePreview()
})
</script>

<template>
  <div v-if="delivery">
    <div class="page-title">
      <div>
        <RouterLink to="/deliveries">← Back to deliveries</RouterLink>
        <h1>{{ delivery.customer?.name }}</h1>
        <p>{{ delivery.delivery_number }} · Driver: {{ delivery.driver?.name }}</p>
      </div>
      <StatusBadge :status="delivery.status" />
    </div>

    <AlertMessage :message="error" />
    <AlertMessage v-if="success" :message="success" class="success" />

    <section v-if="isAssignedDriver && delivery.status === 'draft'" class="panel waiting-panel">
      <div>
        <h2>Waiting for warehouse loading</h2>
        <p>The warehouse manager must load the invoice quantities into your vehicle before you can start.</p>
      </div>
    </section>

    <section v-if="canStartDelivery || canConfirmDelivery" class="panel driver-action-panel">
      <div>
        <h2 v-if="delivery.status === 'loaded'">Vehicle is loaded</h2>
        <h2 v-else>Delivery is in progress</h2>
        <p v-if="delivery.status === 'loaded'">Start the route, or confirm after the store receives the products.</p>
        <p v-else>Upload the signed invoice or delivery proof, then confirm the delivery and record the sale.</p>
        <p v-if="canConfirmDelivery && !hasRequiredDocument" class="document-required-warning">
          A document is required before this delivery can be closed.
        </p>
      </div>
      <div class="driver-action-buttons">
        <button
          v-if="canStartDelivery"
          class="primary large-action"
          :disabled="loading"
          @click="action('start')"
        >
          Start delivery
        </button>
        <button
          v-if="canConfirmDelivery"
          class="primary large-action"
          :disabled="loading || !hasRequiredDocument"
          :title="hasRequiredDocument ? 'Close delivery and record sale' : 'Upload a document first'"
          @click="action('deliver')"
        >
          {{ hasRequiredDocument ? 'Confirm delivered & record sale' : 'Upload document to close' }}
        </button>
      </div>
    </section>

    <div class="delivery-steps">
      <div v-for="(step, index) in steps" :key="step.label" :class="{ done: step.done, active: step.active }">
        <span>{{ index + 1 }}</span><small>{{ step.label }}</small>
      </div>
    </div>

    <section v-if="canManageDelivery && !['delivered', 'cancelled'].includes(delivery.status)" class="panel next-action-panel">
      <div>
        <h2>Warehouse controls</h2>
        <p v-if="delivery.status === 'draft'">Load the invoice quantities from the main warehouse into the assigned driver vehicle.</p>
        <p v-else>Upload at least one document before confirming the completed delivery.</p>
        <p v-if="canConfirmDelivery && !hasRequiredDocument" class="document-required-warning">
          Closing is locked until an invoice or delivery document is uploaded.
        </p>
      </div>
      <div class="action-bar">
        <button v-if="delivery.status === 'draft'" class="primary" :disabled="loading" @click="action('load')">Load vehicle</button>
        <button v-if="delivery.status === 'draft'" class="danger" :disabled="loading" @click="removeDelivery">Delete draft</button>
        <button v-if="delivery.status === 'loaded'" class="primary" :disabled="loading" @click="action('start')">Start delivery</button>
        <button
          v-if="['loaded', 'in_transit'].includes(delivery.status)"
          class="primary"
          :disabled="loading || !hasRequiredDocument"
          @click="action('deliver')"
        >
          {{ hasRequiredDocument ? 'Confirm delivered' : 'Upload document first' }}
        </button>
        <button class="danger" :disabled="loading" @click="action('cancel')">Cancel delivery</button>
      </div>
    </section>

    <div class="cards delivery-summary-cards">
      <article><small>Total invoice quantity</small><strong>{{ formatQuantity(totalQuantity) }}</strong></article>
      <article><small>Source</small><strong class="card-text">{{ delivery.source_location?.name }}</strong></article>
      <article><small>Driver vehicle</small><strong class="card-text">{{ delivery.driver_location?.name }}</strong></article>
      <article><small>Documents</small><strong>{{ delivery.documents?.length || 0 }}</strong><span>{{ hasRequiredDocument ? 'Ready to close' : 'Required before closing' }}</span></article>
    </div>

    <div class="grid-2">
      <section class="panel">
        <div class="panel-heading">
          <div>
            <h2>Invoice quantities</h2>
            <p>These quantities move through the delivery workflow.</p>
          </div>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Product</th><th>Package</th><th>Quantity</th><th>Note</th></tr></thead>
            <tbody>
              <tr v-for="item in delivery.items" :key="item.id">
                <td><strong>{{ item.product?.name }}</strong><small>{{ item.product?.sku }}</small></td>
                <td>{{ packageLabel(item.product) || '—' }}</td>
                <td class="quantity-cell">{{ formatQuantity(item.quantity, item.product?.unit) }}</td>
                <td>{{ item.notes || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="panel documents-panel">
        <div class="panel-heading">
          <div>
            <h2>Invoice and delivery documents</h2>
            <p>Upload a PDF, photo, Word, Excel, CSV, text or RTF file up to 20 MB.</p>
          </div>
          <span :class="['document-status', hasRequiredDocument ? 'ready' : 'required']">
            {{ hasRequiredDocument ? 'Document added' : 'Required' }}
          </span>
        </div>

        <form class="upload-form" @submit.prevent="upload">
          <select v-model="documentType">
            <option value="invoice">Invoice</option>
            <option value="proof_of_delivery">Proof of delivery</option>
            <option value="other">Other</option>
          </select>
          <input v-model="documentNumber" placeholder="Document number (optional)" />
          <input
            id="document-file"
            type="file"
            accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif,.doc,.docx,.xls,.xlsx,.csv,.txt,.rtf"
            required
            @change="chooseFile"
          />
          <button class="primary" :disabled="documentBusy">
            {{ documentBusy ? 'Please wait…' : 'Upload document' }}
          </button>
        </form>

        <div v-if="!delivery.documents?.length" class="document-empty">
          <strong>No document uploaded</strong>
          <span>The delivery cannot be closed until at least one document is added.</span>
        </div>

        <div v-else class="document-grid">
          <article v-for="doc in delivery.documents" :key="doc.id" class="document-card">
            <button
              v-if="isPreviewable(doc)"
              type="button"
              class="document-thumbnail"
              :title="`Preview ${doc.original_name}`"
              @click="openPreview(doc)"
            >
              <img v-if="thumbnailUrls[doc.id]" :src="thumbnailUrls[doc.id]" :alt="doc.original_name" />
              <span v-else-if="isPdf(doc)" class="file-tile pdf">PDF</span>
              <span v-else-if="isText(doc)" class="file-tile">TEXT</span>
              <span v-else class="file-tile">{{ fileExtension(doc.original_name) }}</span>
            </button>
            <div v-else class="document-thumbnail static">
              <span class="file-tile">{{ fileExtension(doc.original_name) }}</span>
            </div>

            <div class="document-info">
              <strong :title="doc.original_name">{{ doc.original_name }}</strong>
              <small>{{ typeLabel(doc.type) }} · {{ doc.document_number || 'No document number' }}</small>
              <small>{{ formatFileSize(doc.file_size) }} · Uploaded by {{ doc.uploader?.name || 'User' }}</small>
            </div>

            <div class="document-actions">
              <button v-if="isPreviewable(doc)" type="button" @click="openPreview(doc)">Preview</button>
              <button type="button" @click="download(doc)">Download</button>
              <button
                v-if="canDeleteDocument(doc)"
                type="button"
                class="danger"
                :disabled="documentBusy"
                @click="removeDocument(doc)"
              >
                Delete
              </button>
            </div>
          </article>
        </div>
      </section>
    </div>

    <section v-if="delivery.notes" class="panel"><h2>Delivery note</h2><p>{{ delivery.notes }}</p></section>

    <div v-if="previewDocument" class="document-modal-backdrop" @click.self="closePreview">
      <section class="document-modal" role="dialog" aria-modal="true" aria-label="Document preview">
        <header>
          <div>
            <strong>{{ previewDocument.original_name }}</strong>
            <small>{{ typeLabel(previewDocument.type) }} · {{ formatFileSize(previewDocument.file_size) }}</small>
          </div>
          <button type="button" @click="closePreview">Close</button>
        </header>

        <div class="document-preview-area">
          <div v-if="previewLoading" class="empty">Loading preview…</div>
          <img
            v-else-if="isImage(previewDocument) && previewUrl"
            :src="previewUrl"
            :alt="previewDocument.original_name"
          />
          <iframe
            v-else-if="previewUrl"
            :src="previewUrl"
            :title="previewDocument.original_name"
          />
        </div>

        <footer>
          <button type="button" @click="download(previewDocument)">Download original</button>
          <button
            v-if="canDeleteDocument(previewDocument)"
            type="button"
            class="danger"
            @click="removeDocument(previewDocument)"
          >
            Delete document
          </button>
        </footer>
      </section>
    </div>
  </div>
</template>
