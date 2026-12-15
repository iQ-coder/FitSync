import { useState } from 'react'
import { useApi } from '../lib/hooks'
import { todayISO, usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import MealTracking from './MealTracking'
import { Badge, Button, Card, Empty, ErrorBox, Loader, Page, StatusBadge, Tabs } from '../components/ui'

export function PlanView({ plan }) {
  const { t, date, number, money } = usePrefs()
  const today = todayISO()
  const current = plan.is_active && plan.start_date <= today && plan.end_date >= today
  const macros = plan.macros_target || {}

  return (
    <Card>
      <div className="row between wrap gap">
        <div>
          <div className="row gap-sm wrap">
            <h3 className="m0">{plan.title}</h3>
            {current ? <Badge tone="green">{t('Current')}</Badge> : <StatusBadge status={plan.is_active ? 'scheduled' : 'inactive'} />}
            <Badge tone="blue">{t(plan.plan_duration_type === 'monthly' ? 'Monthly' : 'Weekly')}</Badge>
          </div>
          <p className="muted small m0">
            {plan.nutritionist_name && `${t('By {name}', { name: plan.nutritionist_name })} · `}
            {date(plan.start_date)} → {date(plan.end_date)}
            {plan.price ? ` · ${money(plan.price)}` : ''}
          </p>
        </div>
      </div>
      {plan.description && <p>{plan.description}</p>}

      <div className="macro-chips">
        <div className="macro-chip"><span>{t('Calories')}</span><strong>{number(plan.daily_calories_target)} {t('kcal')}</strong></div>
        {macros.protein_g != null && <div className="macro-chip"><span>{t('Protein')}</span><strong>{number(macros.protein_g)} {t('g')}</strong></div>}
        {macros.carbs_g != null && <div className="macro-chip"><span>{t('Carbs')}</span><strong>{number(macros.carbs_g)} {t('g')}</strong></div>}
        {macros.fat_g != null && <div className="macro-chip"><span>{t('Fat')}</span><strong>{number(macros.fat_g)} {t('g')}</strong></div>}
      </div>

      <h4>{t('Meals')}</h4>
      <table className="table">
        <thead>
          <tr>
            <th>{t('Time')}</th>
            <th>{t('Meal')}</th>
            <th className="end">{t('kcal')}</th>
            <th className="end">{t('P / C / F')}</th>
          </tr>
        </thead>
        <tbody>
          {plan.meals.map((m) => (
            <tr key={m.meal_id}>
              <td className="muted">{m.scheduled_time || '—'}</td>
              <td>
                <strong>{m.name}</strong> <span className="muted small">· {t(m.meal_type.replace('_', ' ').replace(/^./, (c) => c.toUpperCase()))}</span>
                {m.description && <div className="small muted">{m.description}</div>}
              </td>
              <td className="end">{number(m.calories)}</td>
              <td className="end muted small">
                {m.protein_g ?? '–'} / {m.carbs_g ?? '–'} / {m.fats_g ?? '–'}
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      {plan.supplements.length > 0 && (
        <>
          <h4>{t('Supplements')}</h4>
          <div className="list">
            {plan.supplements.map((s) => (
              <div key={s.supplement_id} className="row between wrap">
                <span>
                  <strong>{s.name}</strong> {s.brand && <span className="muted small">({s.brand})</span>}
                </span>
                <span className="muted small">
                  {s.dosage} · {s.frequency}
                  {s.timing ? ` · ${s.timing}` : ''}
                </span>
              </div>
            ))}
          </div>
        </>
      )}
    </Card>
  )
}

export default function Nutrition() {
  const { t } = usePrefs()
  const [tab, setTab] = useState('diary')
  const plans = useApi(tab === 'plan' ? '/nutrition-plans' : null)
  const list = plans.data?.data || []

  return (
    <div className="page">
      <Tabs
        tabs={[
          { key: 'diary', label: t('Food diary') },
          { key: 'plan', label: t('My diet plan') },
        ]}
        value={tab}
        onChange={setTab}
      />
      {tab === 'diary' ? (
        <MealTracking />
      ) : (
        <Page eyebrow={t('FROM YOUR NUTRITIONIST')} title={t('Diet plans')} subtitle={t('Meal and supplement reminders are created automatically from your plan.')}>
          <ErrorBox message={plans.error} onRetry={plans.reload} />
          {plans.loading && !plans.data && <Loader />}
          {plans.data && list.length === 0 && (
            <Empty
              icon="◉"
              title={t('No diet plan yet')}
              text={t('Book a consultation with a nutritionist to get a personal plan.')}
              action={<Link to="/discover?type=nutritionists"><Button>{t('Find a nutritionist')}</Button></Link>}
            />
          )}
          <div className="stack-lg">
            {list.map((p) => (
              <PlanView key={p.nutrition_plan_id} plan={p} />
            ))}
          </div>
        </Page>
      )}
    </div>
  )
}
