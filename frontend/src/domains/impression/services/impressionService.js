import { filenameFromDisposition } from '@/domains/impression/printPreviewHtml'
import api from '@/services/api'

export const impressionService = {
  async getSettings() {
    const { data } = await api.get('/impressions/settings')
    return data
  },

  async fetchDocument(type, id, { format = 'html', page, orientation, disposition = 'inline', from, to, template, projectId, seal } = {}) {
    const params = { format, page, orientation, disposition, from, to, template, projectId }
    if (seal === true || seal === 1 || seal === '1') params.seal = 1
    else if (seal === false || seal === 0 || seal === '0') params.seal = 0
    const response = await api.get(`/impressions/documents/${type}/${id}`, {
      params,
      responseType: 'blob',
    })
    const blob = response.data
    const filename = filenameFromDisposition(response.headers?.['content-disposition'])
    if (filename && filename !== 'Document') blob.filename = filename
    return blob
  },

  async printTable(tableType, payload) {
    const { data } = await api.post(`/impressions/tables/${tableType}/print`, payload, {
      responseType: 'blob',
    })
    return data
  },

  async exportTable(tableType, payload) {
    const { data } = await api.post(`/impressions/tables/${tableType}/export`, payload, {
      responseType: 'blob',
    })
    return data
  },
}
