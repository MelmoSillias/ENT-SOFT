import { shallowRef } from 'vue'
import { choosePreviewTitle, preparePrintHtml } from '@/domains/impression/printPreviewHtml'

const request = shallowRef(null)
let nextId = 0

export const printPreview = request

function baseHref() {
  return typeof document !== 'undefined' ? document.baseURI : ''
}

function revokePreviewSrc(src) {
  if (src) URL.revokeObjectURL(src)
}

export function openPrintPreview(options = {}) {
  const id = ++nextId
  const prepared = options.html ? preparePrintHtml(options.html, baseHref()) : ''
  revokePreviewSrc(request.value?.src)
  request.value = {
    id,
    title: options.title || choosePreviewTitle(prepared) || 'Document',
    html: prepared,
    src: '',
    loading: Boolean(options.loading) && !prepared && !options.src,
    error: options.error || '',
  }
  return id
}

export function beginPrintPreview(title = 'Document') {
  return openPrintPreview({ title, loading: true })
}

export function resolvePrintPreview(id, html, fallbackTitle = '') {
  if (!request.value || request.value.id !== id) return
  const prepared = preparePrintHtml(html, baseHref())
  revokePreviewSrc(request.value.src)
  request.value = {
    id,
    title: choosePreviewTitle(prepared, fallbackTitle),
    html: prepared,
    src: '',
    loading: false,
    error: '',
  }
}

export function resolvePdfPreview(id, blob, fallbackTitle = '') {
  if (!request.value || request.value.id !== id) return
  const src = URL.createObjectURL(blob)
  revokePreviewSrc(request.value.src)
  request.value = {
    id,
    title: fallbackTitle || 'Document',
    html: '',
    src,
    loading: false,
    error: '',
  }
}

export function failPrintPreview(id, message) {
  if (!request.value || request.value.id !== id) return false
  revokePreviewSrc(request.value.src)
  request.value = {
    ...request.value,
    loading: false,
    html: '',
    src: '',
    error: message || 'Impossible de préparer ce document.',
  }
  return true
}

export function closePrintPreview() {
  revokePreviewSrc(request.value?.src)
  request.value = null
}

export async function presentHtmlPreview(produceHtml, options = {}) {
  const id = beginPrintPreview(options.title || 'Document')
  try {
    const html = await produceHtml()
    if (!request.value || request.value.id !== id) return { open: false, failed: false, message: '' }
    if (!String(html || '').trim()) {
      const message = 'Ce document est vide.'
      failPrintPreview(id, message)
      return { open: true, failed: true, message }
    }
    resolvePrintPreview(id, html, options.title || '')
    return { open: true, failed: false, message: '' }
  } catch (error) {
    const message = options.errorMessage
      ? await options.errorMessage(error)
      : 'Impossible de préparer ce document.'
    return { open: failPrintPreview(id, message), failed: true, message }
  }
}

export async function presentPdfPreview(produceBlob, options = {}) {
  const id = beginPrintPreview(options.title || 'Document')
  try {
    const blob = await produceBlob()
    if (!request.value || request.value.id !== id) return { open: false, failed: false, message: '' }
    if (!(blob instanceof Blob) || blob.size === 0) {
      const message = 'Ce document est vide.'
      failPrintPreview(id, message)
      return { open: true, failed: true, message }
    }
    resolvePdfPreview(id, blob, options.title || blob.filename || '')
    return { open: true, failed: false, message: '' }
  } catch (error) {
    const message = options.errorMessage
      ? await options.errorMessage(error)
      : 'Impossible de préparer ce document.'
    return { open: failPrintPreview(id, message), failed: true, message }
  }
}
