import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { fetchRecent, fetchWeather, type Icon, type RecentPlace, type Units, type WeatherQuery, type WeatherResponse } from './api'
import './App.css'

const ICONS: Record<Icon, { day: string; night: string }> = {
  clear: { day: '☀️', night: '🌙' },
  'partly-cloudy': { day: '⛅', night: '☁️' },
  cloudy: { day: '☁️', night: '☁️' },
  fog: { day: '🌫️', night: '🌫️' },
  drizzle: { day: '🌦️', night: '🌧️' },
  rain: { day: '🌧️', night: '🌧️' },
  snow: { day: '❄️', night: '❄️' },
  thunder: { day: '⛈️', night: '⛈️' },
}

const DEFAULT_CITY = 'Manila'

function formatDay(date: string, index: number) {
  if (index === 0) return 'Today'
  return new Date(`${date}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short' })
}

function App() {
  const [city, setCity] = useState('')
  const [units, setUnits] = useState<Units>('metric')
  const [query, setQuery] = useState<WeatherQuery>({ city: DEFAULT_CITY })
  const [data, setData] = useState<WeatherResponse | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const [slow, setSlow] = useState(false)
  const [recent, setRecent] = useState<RecentPlace[]>([])
  const controller = useRef<AbortController | null>(null)

  const load = useCallback(async (q: WeatherQuery, u: Units) => {
    controller.current?.abort()
    const ctrl = new AbortController()
    controller.current = ctrl

    setLoading(true)
    setError(null)
    // Render's free tier sleeps when idle; the first request can take ~30-60s.
    const slowTimer = window.setTimeout(() => setSlow(true), 4000)

    try {
      setData(await fetchWeather(q, u, ctrl.signal))
      // The API just saved this search to Supabase; refresh the "recent" list.
      fetchRecent().then(setRecent)
    } catch (err) {
      if (err instanceof DOMException && err.name === 'AbortError') return
      setError(err instanceof Error ? err.message : 'Something went wrong.')
    } finally {
      window.clearTimeout(slowTimer)
      if (controller.current === ctrl) {
        setLoading(false)
        setSlow(false)
      }
    }
  }, [])

  useEffect(() => {
    load(query, units)
  }, [query, units, load])

  function onSubmit(e: FormEvent) {
    e.preventDefault()
    const name = city.trim()
    if (name.length < 2) {
      setError('Type at least 2 letters of a city name.')
      return
    }
    setQuery({ city: name })
  }

  function locateMe() {
    if (!navigator.geolocation) {
      setError('Your browser does not support location.')
      return
    }
    setLoading(true)
    navigator.geolocation.getCurrentPosition(
      (pos) => setQuery({ lat: pos.coords.latitude, lon: pos.coords.longitude }),
      () => {
        setLoading(false)
        setError('Location permission was denied. Search for a city instead.')
      },
      { timeout: 10000 },
    )
  }

  const theme = data ? `${data.current.icon} ${data.current.is_day ? 'day' : 'night'}` : 'partly-cloudy day'
  const place = data && [data.location.region, data.location.country].filter(Boolean).join(', ')

  return (
    <div className={`app ${theme}`}>
      <main className="shell">
        <header className="top">
          <h1>Weather Check</h1>
          <div className="units" role="group" aria-label="Units">
            <button type="button" aria-pressed={units === 'metric'} onClick={() => setUnits('metric')}>
              °C
            </button>
            <button type="button" aria-pressed={units === 'imperial'} onClick={() => setUnits('imperial')}>
              °F
            </button>
          </div>
        </header>

        <form className="search" onSubmit={onSubmit}>
          <label htmlFor="city" className="visually-hidden">
            City
          </label>
          <input
            id="city"
            type="search"
            placeholder="Search a city, e.g. Tokyo"
            value={city}
            onChange={(e) => setCity(e.target.value)}
            autoComplete="off"
          />
          <button type="submit" disabled={loading}>
            Search
          </button>
          <button type="button" className="ghost" onClick={locateMe} disabled={loading} title="Use my location">
            📍
          </button>
        </form>

        {recent.length > 0 && (
          <nav className="recent" aria-label="Recent searches">
            <span>Recent:</span>
            {recent.map((place) => (
              <button
                key={`${place.name}|${place.region}|${place.country}`}
                type="button"
                title={[place.region, place.country].filter(Boolean).join(', ')}
                onClick={() => {
                  setCity(place.name)
                  setQuery({ city: [place.name, place.country].filter(Boolean).join(', ') })
                }}
              >
                {place.name}
              </button>
            ))}
          </nav>
        )}

        <div aria-live="polite">
          {error && <p className="notice error">{error}</p>}
          {loading && slow && <p className="notice">Waking up the weather server… this can take up to a minute.</p>}
        </div>

        {data && (
          <section className={`card current ${loading ? 'is-loading' : ''}`} aria-busy={loading}>
            <div className="where">
              <h2>{data.location.name}</h2>
              {place && <p>{place}</p>}
            </div>
            <div className="now">
              <span className="big-icon" aria-hidden="true">
                {ICONS[data.current.icon][data.current.is_day ? 'day' : 'night']}
              </span>
              <span className="temp">
                {Math.round(data.current.temperature)}
                <small>{data.units.temperature}</small>
              </span>
            </div>
            <p className="desc">{data.current.description}</p>
            <dl className="stats">
              <div>
                <dt>Feels like</dt>
                <dd>
                  {Math.round(data.current.feels_like)}
                  {data.units.temperature}
                </dd>
              </div>
              <div>
                <dt>Humidity</dt>
                <dd>{data.current.humidity}%</dd>
              </div>
              <div>
                <dt>Wind</dt>
                <dd>
                  {Math.round(data.current.wind_speed)} {data.units.wind}
                </dd>
              </div>
              <div>
                <dt>Precip.</dt>
                <dd>
                  {data.current.precipitation} {data.units.precipitation}
                </dd>
              </div>
            </dl>
          </section>
        )}

        {data && (
          <section className={`card forecast ${loading ? 'is-loading' : ''}`}>
            <h3>7-day forecast</h3>
            <ul>
              {data.daily.map((day, i) => (
                <li key={day.date}>
                  <span className="day">{formatDay(day.date, i)}</span>
                  <span className="icon" title={day.description} aria-label={day.description}>
                    {ICONS[day.icon].day}
                  </span>
                  <span className="rain">{day.precipitation_chance ? `${day.precipitation_chance}%` : ''}</span>
                  <span className="range">
                    <strong>{Math.round(day.max)}°</strong> {Math.round(day.min)}°
                  </span>
                </li>
              ))}
            </ul>
          </section>
        )}

        {!data && loading && <div className="card skeleton" aria-label="Loading weather" />}

        <footer>
          Data from <a href="https://open-meteo.com/">Open-Meteo</a>
        </footer>
      </main>
    </div>
  )
}

export default App
