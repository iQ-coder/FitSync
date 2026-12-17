import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { turnPushOff, turnPushOn, usePush } from '../lib/push'
import { Button, Card, StatusBadge } from './ui'

const HELP = {
  off: 'Get bookings, messages and reminders on this device, also when FitSync is closed.',
  ios: 'On iPhone, first put FitSync on the home screen: in Safari tap the Share button, then "Add to Home Screen". Open FitSync from there and turn notifications on.',
  denied: 'Notifications are blocked for FitSync. Allow them in the settings of your phone or browser, then open FitSync again.',
  unsupported: 'This browser cannot receive notifications. Try Chrome, Edge, Firefox or Safari.',
}

/** Turn notifications for a closed app on or off, for this device. */
export function PushSetting() {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const state = usePush()
  const [busy, setBusy] = useState(null)

  const run = (name, action) => async () => {
    setBusy(name)
    try {
      const message = await action()
      if (message) toast(t(message))
    } catch (e) {
      toast(t(e.response ? errorMessage(e) : 'This browser could not turn notifications on. Check the internet connection and try again.'), 'error')
    } finally {
      setBusy(null)
    }
  }

  return (
    <div className="stack-sm">
      <div className="row between wrap gap-sm">
        <span>{t('Notifications on this device')}</span>
        {state === 'on' && (
          <div className="row gap-sm wrap">
            <StatusBadge status="active" />
            <Button size="sm" variant="ghost" busy={busy === 'test'} onClick={run('test', async () => (await api.post('/push/test')).data.message)}>{t('Send a test')}</Button>
            <Button size="sm" variant="subtle" busy={busy === 'off'} onClick={run('off', turnPushOff)}>{t('Turn off')}</Button>
          </div>
        )}
        {state === 'off' && (
          <Button size="sm" busy={busy === 'on'} onClick={run('on', async () => (await turnPushOn()) && 'Notifications are on for this device.')}>{t('Turn on')}</Button>
        )}
      </div>
      {HELP[state] && <p className="muted small m0">{t(HELP[state])}</p>}
    </div>
  )
}

/** Only while they are off and can be turned on. */
export function PushCard() {
  const state = usePush()
  const [wasOff, setWasOff] = useState(false)
  if (!wasOff && (state === 'off' || state === 'ios')) setWasOff(true)
  return wasOff ? <Card><PushSetting /></Card> : null
}
