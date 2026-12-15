
import { usePrefs } from '../lib/prefs'

function NutritionSummary({ calories, goal = 2200 }) {
  const { t, number } = usePrefs()
  const remaining = Math.max(goal - calories, 0)
  const percentage = Math.min(Math.round((calories / goal) * 100), 100)

  return (
    <section className="nutrition-summary">
      <div className="summary-header">
        <div>
          <h2>{t("Today's Nutrition")}</h2>
          <p>{t('Track your daily calorie intake')}</p>
        </div>

        <span className="date-label">{t('Today')}</span>
      </div>

      <div className="calorie-card">
        <div className="calorie-info">
          <span>{t('CALORIES CONSUMED')}</span>
          <h1>
            {number(calories)} <small>/ {number(goal)} {t('kcal')}</small>
          </h1>
          <p>
            {t('{n} kcal remaining', { n: number(remaining) })}
          </p>
        </div>

        <div className="calorie-progress">
          <div className="progress-track">
            <div
              className="progress-fill"
              style={{ width: `${percentage}%` }}
            ></div>
          </div>
          <span>{t('{n}% of daily goal', { n: number(percentage) })}</span>
        </div>
      </div>
    </section>
  )
}

export default NutritionSummary
