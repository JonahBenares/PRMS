import { ref, computed, onMounted, onUnmounted } from 'vue'
import axios from 'axios'

// Shared by every page. Starts empty on purpose: the role is never
// trusted from localStorage, only from the server.
const role = ref('')
export const status = ref('idle') // 'idle' | 'ok' | 'unauthenticated'
let inFlight = null

// masterfiles a power user can add to (same as the true ones in Laravel)
const powerUserModules = ['category', 'enduse', 'items', 'purpose', 'qualifier', 'uom', 'signatories']

const roleKey = computed(() => String(role.value).trim().toLowerCase())

export const isAdmin = computed(() => roleKey.value === 'admin')

export const canAdd = (module) =>
	isAdmin.value || (roleKey.value === 'power user' && powerUserModules.includes(module))

export const refreshRole = () => {
	if (inFlight) return inFlight

	const token = localStorage.getItem('token')
	if (!token) {
		role.value = ''
		status.value = 'unauthenticated'
		return Promise.resolve()
	}

	inFlight = axios.get('/api/dashboard', {
		headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' }
	})
		.then((res) => {
			role.value = res.data.role || ''
			status.value = 'ok'
			localStorage.setItem('role', role.value) // kept only for other code; never read as truth
		})
		.catch((error) => {
			const code = error.response?.status
			if (code === 401 || code === 403) {
				// session is gone
				localStorage.removeItem('token')
				localStorage.removeItem('first_name')
				localStorage.removeItem('role')
				role.value = ''
				status.value = 'unauthenticated'
			}
			// network error: keep the last server-confirmed role; the backend still enforces it
		})
		.finally(() => {
			inFlight = null
		})

	return inFlight
}

export function useRole({ pollMs = 30000 } = {}) {
	let timer = null
	const onFocus = () => refreshRole()
	const onVisible = () => {
		if (document.visibilityState === 'visible') refreshRole()
	}

	onMounted(() => {
		refreshRole()
		timer = setInterval(refreshRole, pollMs)
		window.addEventListener('focus', onFocus)
		document.addEventListener('visibilitychange', onVisible)
	})

	onUnmounted(() => {
		clearInterval(timer)
		window.removeEventListener('focus', onFocus)
		document.removeEventListener('visibilitychange', onVisible)
	})

	return { role, isAdmin, canAdd, status, refreshRole }
}