import { render } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import AiCost from '../../resources/js/cells/ai-cost'

vi.mock('@noerd/react/hooks', () => ({ useFormat: () => ({ currency: { decimal_separator: ',' } }) }))

it('draws four decimals and nothing while no price is known', () => {
    expect(render(<AiCost value={0.0025} />).container.textContent).toBe('0,0025 USD')
    expect(render(<AiCost value={0} />).container.textContent).toBe('0,0000 USD')
    expect(render(<AiCost value={null} />).container.textContent).toBe('')
})
