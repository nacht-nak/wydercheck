export type Units = 'metric' | 'imperial'

export type Icon = 'clear' | 'partly-cloudy' | 'cloudy' | 'fog' | 'drizzle' | 'rain' | 'snow' | 'thunder'

export interface Condition {
  code: number
  description: string
  icon: Icon
}

export interface WeatherResponse {
  location: {
    name: string
    country: string | null
    region: string | null
    latitude: number
    longitude: number
  }
  units: { temperature: string; wind: string; precipitation: string }
  timezone: string
  current: Condition & {
    time: string
    temperature: number
    feels_like: number
    humidity: number
    wind_speed: number
    precipitation: number
    is_day: boolean
  }
  daily: Array<
    Condition & {
      date: string
      max: number
      min: number
      precipitation_chance: number | null
    }
  >
}

export type WeatherQuery = { city: string } | { lat: number; lon: number }

// In production this is the Render URL (set VITE_API_URL in Vercel).
// Locally it is empty, so requests go to /api and Vite proxies them to Laravel.
const API_URL = (import.meta.env.VITE_API_URL ?? '').replace(/\/+$/, '')

export interface RecentPlace {
  name: string
  region: string | null
  country: string | null
  searches: number
  last_searched_at: string
}

/** Recently searched places, stored by the API in Supabase. Fails quietly: it's a nice-to-have. */
export async function fetchRecent(signal?: AbortSignal): Promise<RecentPlace[]> {
  try {
    const response = await fetch(`${API_URL}/api/searches/recent`, {
      headers: { Accept: 'application/json' },
      signal,
    })
    if (!response.ok) return []
    const body = (await response.json()) as { data: RecentPlace[] }
    return body.data
  } catch {
    return []
  }
}

export async function fetchWeather(query: WeatherQuery, units: Units, signal?: AbortSignal): Promise<WeatherResponse> {
  const params = new URLSearchParams({ units })
  if ('city' in query) {
    params.set('city', query.city)
  } else {
    params.set('lat', String(query.lat))
    params.set('lon', String(query.lon))
  }

  let response: Response
  try {
    response = await fetch(`${API_URL}/api/weather?${params}`, {
      headers: { Accept: 'application/json' },
      signal,
    })
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error
    throw new Error("Can't reach the weather server. Check your connection and try again.")
  }

  const body = await response.json().catch(() => null)
  if (!response.ok) {
    throw new Error(body?.message ?? `Something went wrong (HTTP ${response.status}).`)
  }
  return body as WeatherResponse
}
