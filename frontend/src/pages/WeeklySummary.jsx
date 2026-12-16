import { useState } from 'react'
import { useApi } from '../lib/hooks'
import { shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { durationLabel, setLabel } from '../lib/workout'
import { Button, Card, ErrorBox, Grid, Loader, Page, Stat } from '../components/ui'

export default function WeeklySummary() {
  const { t, number, date, shortDate } = usePrefs()
  const [day, setDay] = useState(todayISO())
  const { data, loading, error, reload } = useApi('/weekly-summary', { date: day })
  const d = data?.data
  const now = d?.this_week
  const before = d?.last_week

  const signed = (v, digits = 0) => `${v > 0 ? '+' : v < 0 ? '−' : ''}${number(Math.abs(v), digits)}`
  const lastWeek = (text) => t('Week before: {v}', { v: text })
  const kg = (v, digits = 0) => `${number(v, digits)} ${t('kg')}`
  const kcal = (v) => `${number(v)} ${t('kcal')}`

  const move = (days) => {
    const next = shiftISO(d.week_start, days)
    setDay(next > todayISO() ? todayISO() : next)
  }

  return (
    <Page
      eyebrow={d?.is_current ? t('THIS WEEK SO FAR') : t('YOUR WEEK')}
      title={t('Weekly summary')}
      subtitle={d ? `${date(d.week_start)} – ${date(d.week_end)}` : ''}
      actions={
        d && (
          <>
            <Button variant="ghost" size="sm" onClick={() => move(-7)}>
              ‹ {t('Week before')}
            </Button>
            <Button variant="ghost" size="sm" disabled={d.is_current} onClick={() => move(7)}>
              {t('Next week')} ›
            </Button>
          </>
        )
      }
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !d && <Loader />}
      {d && (
        <div className="stack-lg">
          <Grid cols={3}>
            <Stat
              label={t('Training days')}
              icon="🏋"
              value={`${now.training_days}/${d.goal_days}`}
              tone={now.training_days >= d.goal_days ? 'green' : null}
              hint={lastWeek(number(before.training_days))}
            />
            <Stat label={t('Weight lifted')} icon="▲" value={kg(now.volume_kg)} hint={lastWeek(kg(before.volume_kg))} />
            <Stat label={t('Training time')} icon="⏱" value={durationLabel(now.duration_seconds, t)} hint={lastWeek(durationLabel(before.duration_seconds, t))} />
            <Stat
              label={t('Calories per day')}
              icon="◉"
              value={now.avg_calories === null ? '—' : kcal(now.avg_calories)}
              hint={[d.target_calories && t('Target: {v}', { v: kcal(d.target_calories) }), before.avg_calories !== null && lastWeek(kcal(before.avg_calories))].filter(Boolean).join(' · ') || t('No meals logged')}
            />
            <Stat
              label={t('Protein per day')}
              icon="◈"
              value={now.avg_protein_g === null ? '—' : `${number(now.avg_protein_g)} ${t('g')}`}
              hint={before.avg_protein_g === null ? '' : lastWeek(`${number(before.avg_protein_g)} ${t('g')}`)}
            />
            <Stat
              label={t('Body weight')}
              icon="▥"
              value={now.weight === null ? '—' : kg(now.weight, 1)}
              hint={now.weight === null ? t('No weigh-in this week') : now.weight_change === null ? '' : t('{v} kg since the last weigh-in', { v: signed(now.weight_change, 1) })}
            />
          </Grid>
          <Card title={t('Water per day')}>
            <p className="m0">
              <strong>{now.avg_water_ml === null ? t('No water logged') : `${number(now.avg_water_ml)} ${t('ml')}`}</strong>
              {before.avg_water_ml !== null && <span className="muted small"> · {lastWeek(`${number(before.avg_water_ml)} ${t('ml')}`)}</span>}
            </p>
          </Card>
          {now.food_days > 0 && <p className="muted small m0">{t('Calories and protein are averages of the finished days with logged meals: {n}.', { n: now.food_days })}</p>}

          <Card title={`🏆 ${t('New personal records')}`}>
            {d.records.length === 0 ? (
              <p className="muted m0">{d.is_current ? t('No new records yet this week.') : t('No new records in this week.')}</p>
            ) : (
              <ul className="plain-list">
                {d.records.map((r) => (
                  <li key={r.name} className="row between gap-sm">
                    {r.exercise_id ? (
                      <Link to={`/exercises/${r.exercise_id}`} className="exercise-name">
                        {t(r.name)}
                      </Link>
                    ) : (
                      <strong>{t(r.name)}</strong>
                    )}
                    <strong>{setLabel(r.set, r.tracking, t, number)}</strong>
                  </li>
                ))}
              </ul>
            )}
          </Card>
          {d.is_current && <p className="muted small m0">{t('This week ends on {date}. The week before is shown in full.', { date: shortDate(d.week_end) })}</p>}
        </div>
      )}
    </Page>
  )
}
