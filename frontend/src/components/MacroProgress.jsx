
import { usePrefs } from '../lib/prefs'

const macros = [
  {
    name: 'Protein',
    unit: 'g',
    color: '#E31B23',
    key: 'protein',
  },
  {
    name: 'Carbs',
    unit: 'g',
    color: '#F59E0B',
    key: 'carbs',
  },
  {
    name: 'Fat',
    unit: 'g',
    color: '#3B82F6',
    key: 'fat',
  },
]

function MacroProgress({ totals, goals }) {
  const { t, number } = usePrefs()
  return (
    <section className="macro-section">
      <div className="section-heading">
        <h2>{t('Macronutrients')}</h2>
        <span>{t('Daily targets')}</span>
      </div>

      <div className="macro-grid">
        {macros.map((item) => {
          const macro = { ...item, goal: goals[item.key] }
          const consumed = totals[macro.key] || 0

          const percentage = Math.min(
            (consumed / macro.goal) * 100,
            100
          )

          return (
            <div className="macro-card" key={macro.name}>
              <div className="macro-top">
                <h3>{t(macro.name)}</h3>
                <span>{number(percentage)}%</span>
              </div>

              <div className="macro-amount">
                <strong>{number(consumed, 1)} {t(macro.unit)}</strong>
                <span> / {number(macro.goal)} {t(macro.unit)}</span>
              </div>

              <div className="macro-track">
                <div
                  className="macro-fill"
                  style={{
                    width: `${percentage}%`,
                    backgroundColor: macro.color,
                  }}
                />
              </div>
            </div>
          )
        })}
      </div>
    </section>
  )
}

export default MacroProgress
