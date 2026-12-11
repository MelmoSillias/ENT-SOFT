<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import { paperFromHtml, previewScalesToFit, printSaveName } from '@/domains/impression/printPreviewHtml'
import { closePrintPreview, printPreview } from '@/domains/impression/printPreview'

const frame = ref(null)
const fitScale = ref(1)
const actualSize = ref(false)
const ready = ref(false)
const error = ref('')
let dispose
let timeout

const paper = computed(() => (
  printPreview.value?.src
    ? { width: 210, height: 297, orientation: null, label: 'PDF' }
    : paperFromHtml(printPreview.value?.html || '')
))
const scalesToFit = computed(() => !printPreview.value?.src && previewScalesToFit(printPreview.value?.html || ''))
const dialogWidth = computed(() => (
  printPreview.value?.src
    ? 'min(calc(100vw - 1rem), 56rem)'
    : `min(calc(100vw - 1rem), calc(${paper.value.width}mm + 3.5rem))`
))
const displayError = computed(() => printPreview.value?.error || error.value)
const pending = computed(() => {
  const current = printPreview.value
  if (!current || displayError.value) return false
  return current.loading || !ready.value
})
const showActualSize = computed(() => ready.value && scalesToFit.value && fitScale.value < 0.98)

function clearDocument() {
  clearTimeout(timeout)
  dispose?.()
  dispose = undefined
}

watch(printPreview, (current) => {
  clearDocument()
  ready.value = false
  error.value = ''
  fitScale.value = 1
  actualSize.value = false
  if (current?.src) {
    timeout = setTimeout(() => {
      ready.value = true
      error.value = ''
    }, 600)
  } else if (current?.html) {
    timeout = setTimeout(() => {
      if (!ready.value) error.value = 'Le chargement du document a pris trop de temps. Fermez cet aperçu et réessayez.'
    }, 15000)
  }
}, { flush: 'sync' })

const route = useRoute()
watch(() => route.fullPath, closePrintPreview)
let restorePageTitle = () => {}
onBeforeUnmount(() => {
  restorePageTitle()
  closePrintPreview()
})

function waitForResource(node, isLoaded) {
  if (isLoaded) return Promise.resolve()
  return new Promise((resolve) => {
    const done = () => {
      node.removeEventListener('load', done)
      node.removeEventListener('error', done)
      resolve()
    }
    node.addEventListener('load', done)
    node.addEventListener('error', done)
  })
}

async function waitForInvoicePages(doc) {
  if (!doc.getElementById('invoice-content')) return
  const start = performance.now()
  while (!doc.querySelector('.invoice-pages') && performance.now() - start < 4000) {
    await new Promise((resolve) => requestAnimationFrame(resolve))
  }
}

function stylePreview(doc, iframe, scalable) {
  const style = doc.createElement('style')
  style.media = 'screen'
  // Paginated invoices measure their sheets in millimeters and repaginate on resize.
  // Scaling that document would change the page breaks, so only static documents are fitted.
  style.textContent = scalable
    ? `
      html { background: #e8edf4 !important; }
      body {
        width: var(--preview-paper-width) !important;
        max-width: none !important;
        min-height: var(--preview-paper-height, auto);
        margin: 12px auto !important;
        background: #fff !important;
        box-shadow: 0 1px 4px #0f172a26, 0 8px 20px #0f172a14;
        zoom: var(--preview-paper-scale, 1);
      }
      body:has(.card-sheet) {
        width: max-content !important;
        min-height: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
      }
      .card-sheet { margin-inline: auto; background: #fff; box-shadow: 0 1px 4px #0f172a26, 0 8px 20px #0f172a14; }
      .card-sheet + .card-sheet { margin-top: 12px; }
      .toolbar { display: none !important; }
    `
    : `
      .toolbar { display: none !important; }
      .invoice-pages { align-items: center !important; }
    `
  doc.head.append(style)
  doc.documentElement.style.setProperty('--preview-paper-width', `${paper.value.width}mm`)
  if (paper.value.height) doc.documentElement.style.setProperty('--preview-paper-height', `${paper.value.height}mm`)

  const fitToFrame = () => {
    if (!scalable) {
      fitScale.value = 1
      doc.documentElement.style.setProperty('--preview-paper-scale', '1')
      return
    }
    if (iframe.clientWidth < 48) return
    const paperWidth = (paper.value.width * 96) / 25.4
    const raw = (iframe.clientWidth - 48) / paperWidth
    fitScale.value = raw >= 0.98 ? 1 : Math.min(1, Math.max(0.2, raw))
    doc.documentElement.style.setProperty('--preview-paper-scale', actualSize.value ? '1' : String(fitScale.value || 1))
  }
  const resizeObserver = new ResizeObserver(fitToFrame)
  resizeObserver.observe(iframe)
  const stopWatchingSize = watch(actualSize, fitToFrame)
  fitToFrame()
  return () => {
    resizeObserver.disconnect()
    stopWatchingSize()
  }
}

async function loadDocument(event) {
  const request = printPreview.value
  const iframe = event.currentTarget
  if (!request || iframe !== frame.value || dispose) return
  if (request.src) {
    dispose = () => {}
    clearTimeout(timeout)
    ready.value = true
    error.value = ''
    return
  }
  const doc = iframe.contentDocument
  if (doc?.URL !== 'about:srcdoc') return

  const handleKeydown = (event) => {
    if (event.key === 'Escape') closePrintPreview()
  }
  const preventNavigation = (event) => {
    if (event.target.closest?.('a')) event.preventDefault()
  }
  doc.addEventListener('keydown', handleKeydown)
  doc.addEventListener('click', preventNavigation)
  let stopPreviewSizing
  dispose = () => {
    doc.removeEventListener('keydown', handleKeydown)
    doc.removeEventListener('click', preventNavigation)
    stopPreviewSizing?.()
  }

  try {
    await waitForInvoicePages(doc)
    if (printPreview.value !== request) return
    stopPreviewSizing = stylePreview(doc, iframe, scalesToFit.value)
    await nextTick()
    await Promise.all([...doc.images].map((image) => waitForResource(image, image.complete)))
    await doc.fonts?.ready
    if (printPreview.value !== request) return
    clearTimeout(timeout)
    ready.value = true
    error.value = ''
  } catch {
    if (printPreview.value !== request) return
    clearTimeout(timeout)
    error.value = 'Impossible de préparer ce document pour l’impression.'
  }
}

function frameTitle(frameWindow) {
  try {
    return frameWindow.document?.title || ''
  } catch {
    return ''
  }
}

function printDocument() {
  if (!ready.value || !frame.value?.contentWindow) return
  error.value = ''
  const frameWindow = frame.value.contentWindow
  const filename = printSaveName(frameTitle(frameWindow) || printPreview.value?.title)
  const previousTitle = document.title
  // Chrome nomme « Enregistrer au format PDF » d’après le titre de la page, pas celui de l’aperçu.
  document.title = filename
  try {
    if (frameWindow.document) frameWindow.document.title = filename
  } catch {
    // Le lecteur PDF intégré n’expose pas son document.
  }
  let restored = false
  restorePageTitle = () => {
    if (restored) return
    restored = true
    document.title = previousTitle
    restorePageTitle = () => {}
  }
  window.addEventListener('afterprint', restorePageTitle, { once: true })
  try {
    frameWindow.addEventListener('afterprint', restorePageTitle, { once: true })
  } catch {
    // Le lecteur PDF intégré n’accepte pas cet écouteur.
  }
  try {
    frameWindow.focus()
    frameWindow.print()
  } catch {
    restorePageTitle()
    error.value = 'Impossible d’ouvrir la boîte de dialogue d’impression.'
  }
}
</script>

<template>
  <Dialog
    :visible="Boolean(printPreview)"
    class="print-preview-dialog"
    aria-labelledby="print-preview-heading"
    modal
    block-scroll
    :draggable="false"
    :style="{ width: dialogWidth, maxHeight: 'calc(100dvh - 1rem)' }"
    :content-style="{ padding: 0, overflow: 'hidden' }"
    @update:visible="closePrintPreview"
  >
    <template #header>
      <div class="print-preview__heading">
        <span class="print-preview__icon" aria-hidden="true"><i class="pi pi-print" /></span>
        <div class="print-preview__heading-text">
          <h2 id="print-preview-heading">Aperçu d’impression</h2>
          <p v-if="printPreview?.title && printPreview.title !== 'Document'">{{ printPreview.title }}</p>
        </div>
      </div>
    </template>

    <div class="print-preview__stage" :aria-busy="pending" :style="{ '--preview-paper-width': `${paper.width}mm` }">
      <iframe
        v-if="printPreview?.html || printPreview?.src"
        :key="`print-frame-${printPreview.id}`"
        ref="frame"
        :title="printPreview.title || 'Document à imprimer'"
        :src="printPreview.src || undefined"
        :srcdoc="printPreview.src ? undefined : printPreview.html"
        :sandbox="printPreview.src ? undefined : 'allow-same-origin allow-modals allow-scripts'"
        class="print-preview__frame"
        :class="{ 'print-preview__frame--loading': !ready && !printPreview.src }"
        @load="loadDocument"
      />
      <div v-if="pending" class="print-preview__skeleton" aria-hidden="true" />
      <p v-if="displayError" class="print-preview__status" role="alert">
        <i class="pi pi-exclamation-circle" aria-hidden="true" />{{ displayError }}
      </p>
      <p v-else-if="pending" class="print-preview__status" role="status">
        <i class="pi pi-spin pi-spinner" aria-hidden="true" />Préparation du document…
      </p>
    </div>

    <template #footer>
      <div class="print-preview__toolbar">
        <span v-if="ready" class="print-preview__format"><i class="pi pi-file" aria-hidden="true" />{{ paper.label }}</span>
        <div class="print-preview__actions">
          <Button
            v-if="showActualSize"
            label="Taille réelle"
            severity="secondary"
            :text="!actualSize"
            :outlined="actualSize"
            :aria-pressed="actualSize"
            @click="actualSize = !actualSize"
          />
          <Button label="Fermer" severity="secondary" outlined @click="closePrintPreview" />
          <Button label="Imprimer" icon="pi pi-print" :disabled="!ready" @click="printDocument" />
        </div>
      </div>
    </template>
  </Dialog>
</template>

<style scoped>
.print-preview__heading {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
  padding-inline-end: 0.5rem;
}

.print-preview__icon {
  display: grid;
  width: 2.75rem;
  height: 2.75rem;
  flex: none;
  place-items: center;
  border-radius: 999px;
  background: color-mix(in srgb, var(--pv-accent-soft) 80%, white);
  color: var(--pv-accent-strong);
}

.print-preview__heading-text {
  min-width: 0;
}

.print-preview__heading h2,
.print-preview__heading p {
  margin: 0;
}

.print-preview__heading h2 {
  color: var(--pv-accent-strong);
  font-size: 1.05rem;
  font-weight: 700;
  line-height: 1.25;
}

.print-preview__heading p {
  margin-top: 0.125rem;
  overflow: hidden;
  color: var(--pv-text-muted);
  font-size: 0.875rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.print-preview__stage {
  position: relative;
  height: min(68dvh, calc(100dvh - 11rem));
  border-block: 1px solid var(--pv-surface-border);
  background: #e8edf4;
}

.print-preview__frame {
  display: block;
  width: 100%;
  height: 100%;
  border: 0;
  background: #e8edf4;
}

.print-preview__frame--loading {
  visibility: hidden;
}

.print-preview__skeleton {
  position: absolute;
  top: 1rem;
  left: 50%;
  width: min(var(--preview-paper-width, 210mm), calc(100% - 2rem));
  height: min(72%, 297mm);
  transform: translateX(-50%);
  background: #fff;
}

.print-preview__status {
  position: absolute;
  top: 50%;
  left: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;
  width: min(28rem, calc(100% - 2rem));
  margin: 0;
  color: var(--pv-text, #14212b);
  font-weight: 600;
  text-align: center;
  transform: translate(-50%, -50%);
}

.print-preview__toolbar,
.print-preview__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.print-preview__toolbar {
  width: 100%;
}

.print-preview__format {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  min-height: 2.75rem;
  color: var(--pv-text-muted);
  font-size: 0.875rem;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.print-preview__actions {
  justify-content: flex-end;
  margin-inline-start: auto;
}

.print-preview__actions :deep(.p-button) {
  min-height: 2.75rem;
}
</style>

<style>
.print-preview-dialog .p-dialog-close-button {
  width: 2.75rem;
  height: 2.75rem;
}
</style>
