import { presentHtmlPreview, presentPdfPreview } from '@/domains/impression/printPreview'
import { impressionService } from '@/domains/impression/services/impressionService'
import { usePrintSettingsStore } from '@/domains/impression/stores/printSettings'
import { useAppToast } from '@/domains/shared/composables/useAppToast'

const openBlob = (blob, { filename, openInNewTab = true, download = false } = {}) => {
  const url = URL.createObjectURL(blob)

  if (download && filename) {
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    link.click()
  }

  if (openInNewTab) {
    window.open(url, '_blank', 'noopener,noreferrer')
  }

  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

async function previewResult(task, present, { title, summary, toast, errorMessage }) {
  const result = await present(task, { title, errorMessage })
  if (result.failed && !result.open) {
    toast.add({ severity: 'error', summary, detail: result.message })
  }
}

const extensionForFormat = (format) => {
  const map = { html: 'html', pdf: 'pdf', excel: 'xlsx', csv: 'csv', word: 'docx' }
  return map[format] || format
}

export async function readPrintError(error) {
  const data = error?.response?.data
  if (data instanceof Blob) {
    try {
      const text = await data.text()
      const json = JSON.parse(text)
      return json.error || text
    } catch {
      return 'Erreur lors de l\'impression / export.'
    }
  }
  return error?.response?.data?.error || error?.message || 'Erreur lors de l\'impression / export.'
}

export function usePrintDocument() {
  const printSettingsStore = usePrintSettingsStore()
  const toast = useAppToast()

  const printDocument = (type, id, options = {}) => previewResult(async () => {
    await printSettingsStore.fetchSettings()
    const blob = await impressionService.fetchDocument(type, id, {
      format: 'html',
      page: options.page || printSettingsStore.defaultPageFor(type),
      orientation: options.orientation || printSettingsStore.defaultOrientationFor(type),
      disposition: 'inline',
      from: options.from,
      to: options.to,
      template: options.template,
      projectId: options.projectId,
      seal: options.seal,
    })
    return blob.text()
  }, presentHtmlPreview, { summary: 'Impression', toast, errorMessage: readPrintError })

  const exportDocument = async (type, id, format = 'pdf', options = {}) => {
    const forceDownload = Boolean(options.download)
    if (format === 'html' && !forceDownload) {
      await printDocument(type, id, options)
      return
    }
    if (format === 'pdf' && !forceDownload) {
      await previewResult(async () => {
        await printSettingsStore.fetchSettings()
        return impressionService.fetchDocument(type, id, {
          format,
          page: options.page || printSettingsStore.defaultPageFor(type),
          orientation: options.orientation || printSettingsStore.defaultOrientationFor(type),
          disposition: 'inline',
          template: options.template,
          projectId: options.projectId,
          seal: options.seal,
        })
      }, presentPdfPreview, { summary: 'Impression', toast, errorMessage: readPrintError })
      return
    }
    try {
      await printSettingsStore.fetchSettings()
      const blob = await impressionService.fetchDocument(type, id, {
        format,
        page: options.page || printSettingsStore.defaultPageFor(type),
        orientation: options.orientation || printSettingsStore.defaultOrientationFor(type),
        disposition: 'attachment',
        template: options.template,
        projectId: options.projectId,
        seal: options.seal,
      })
      const filename = `${type}-${String(id).slice(0, 8)}.${extensionForFormat(format)}`
      openBlob(blob, {
        filename,
        openInNewTab: !forceDownload && format === 'word',
        download: forceDownload || format !== 'word',
      })
    } catch (error) {
      toast.add({ severity: 'error', summary: 'Export', detail: await readPrintError(error) })
    }
  }

  return { printDocument, exportDocument }
}

function tablePayloadBase(options = {}) {
  return {
    title: options.title || '',
    filters: options.filters || {},
    filters_summary: options.filters_summary || options.filtersSummary || '',
    columns: options.columns || [],
    rows: options.rows || [],
    totals: options.totals || [],
    results: options.results || [],
    search: options.search || '',
  }
}

export function useTablePrint() {
  const printSettingsStore = usePrintSettingsStore()
  const toast = useAppToast()

  const printTable = (tableType, options = {}) => previewResult(async () => {
    await printSettingsStore.fetchSettings()
    const blob = await impressionService.printTable(tableType, {
      ...tablePayloadBase(options),
      page: options.page || printSettingsStore.defaultPageFor('table'),
      orientation: options.orientation || printSettingsStore.defaultOrientationFor('table'),
    })
    return blob.text()
  }, presentHtmlPreview, { title: options.title, summary: 'Impression', toast, errorMessage: readPrintError })

  return { printTable }
}

export function useTableExport() {
  const printSettingsStore = usePrintSettingsStore()
  const toast = useAppToast()

  const exportTable = async (tableType, format, options = {}) => {
    try {
      await printSettingsStore.fetchSettings()
      const resolvedFormat = format || printSettingsStore.defaultExportFormat
      const blob = await impressionService.exportTable(tableType, {
        format: resolvedFormat,
        ...tablePayloadBase(options),
        page: options.page || printSettingsStore.defaultPageFor('table'),
        orientation: options.orientation || printSettingsStore.defaultOrientationFor('table'),
      })
      const filename = `${tableType}-${new Date().toISOString().slice(0, 10)}.${extensionForFormat(resolvedFormat)}`
      openBlob(blob, {
        filename,
        openInNewTab: ['pdf', 'word'].includes(resolvedFormat),
        download: true,
      })
      toast.add({ severity: 'success', summary: 'Export', detail: 'Export généré avec succès.' })
    } catch (error) {
      toast.add({ severity: 'error', summary: 'Export', detail: await readPrintError(error) })
    }
  }

  return { exportTable }
}
