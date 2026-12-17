import { merged } from './merged'

export default merged(import.meta.glob('./ar/**/*.json', { eager: true, import: 'default' }))
