import { useFormat } from '@noerd/react/hooks'

/** Four decimals: a run usually costs fractions of a cent. */
export default function AiCost({ value }: { value: unknown }) {
    const { currency } = useFormat()

    if (typeof value !== 'number') {
        return null
    }

    return (
        <span className="block text-right tabular-nums" data-agents-cost="">
            {value.toFixed(4).replace('.', currency.decimal_separator)} USD
        </span>
    )
}
