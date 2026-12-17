import { usePrefs } from '../lib/prefs'
import { Badge } from './ui'

const PERKS = {
  standard: ['Gym visits on every day of your membership', 'QR code for the door', 'Member prices on classes'],
  vip: ['Everything in Standard', 'All group classes of this gym are free', 'First place on waiting lists', 'VIP badge at the door'],
}

export function VipBadge() {
  return <span className="badge badge-vip">★ VIP</span>
}

/** "Monthly", with the VIP badge for a VIP membership. */
export function MembershipType({ membership: m }) {
  const { t } = usePrefs()
  return (
    <span className="row gap-sm wrap">
      {t(m.membership_type.charAt(0).toUpperCase() + m.membership_type.slice(1))}
      {m.tier === 'vip' && <VipBadge />}
    </span>
  )
}

export function Perks({ tier }) {
  const { t } = usePrefs()
  return (
    <ul className="perks">
      {PERKS[tier].map((p) => <li key={p}>{t(p)}</li>)}
    </ul>
  )
}

/** What this person pays for a slot, the normal price when it is higher, and why. */
export function SlotPrice({ slot: s }) {
  const { t, money } = usePrefs()
  return (
    <span className="slot-price">
      <strong>{s.price > 0 ? money(s.price) : t('Free')}</strong>
      {s.price_type && <s>{money(s.full_price)}</s>}
      {s.price_type === 'vip' && <VipBadge />}
      {s.price_type === 'member' && <Badge tone="green">{t(s.title ? 'Member price' : 'In your membership')}</Badge>}
    </span>
  )
}

/** What members of the gym would pay for a class, when this person pays more. */
export function MemberOffer({ slot: s }) {
  const { t, money } = usePrefs()
  if (!s.title || s.price <= 0 || s.price_type === 'vip') return null
  const member = s.price_type === null && s.member_price !== null && s.member_price < s.full_price
  const parts = [
    member && `${t('Members')}: ${s.member_price > 0 ? money(s.member_price) : t('Free')}`,
    s.vip_included && `VIP: ${t('Free')}`,
  ].filter(Boolean)
  return parts.length ? <span className="small member-offer">{parts.join(' · ')}</span> : null
}
