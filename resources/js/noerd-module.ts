import type { NoerdModuleApi } from '@noerd/react/runtime'

export default function registerAgents(api: NoerdModuleApi): void {
    api.pages.registerGlob(import.meta.glob('./pages/**/*.tsx'), { prefix: 'noerd-agents' })
    api.cells.registerGlob(import.meta.glob('./cells/**/*.tsx'), { prefix: 'noerd-agents' })
}
