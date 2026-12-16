<script>
import { reactive } from 'vue'

// Module scope: persists across navigation, because this layout remounts on every page
const session = reactive({
    first_name: localStorage.getItem('first_name') || '',
    lastChecked: 0
})
const RECHECK_MS = 5 * 60 * 1000 // verify the token at most every 5 minutes
</script>

<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from "vue";
import { useRouter } from 'vue-router';

const router = useRouter();

const credentials = session;
const loading = ref(false);

const mobileMenuOpen = ref(false);
const masterfileOpen = ref(false);
const profileOpen = ref(false);
const masterfileRef = ref(null);
const profileRef = ref(null);

// Always show just the first word of first_name, regardless of what the backend sends
// (e.g. "Hennelen Tanan" -> "Hennelen", "Glenn" -> "Glenn")
const displayFirstName = computed(() => {
    return (credentials.first_name || '').trim().split(/\s+/)[0] || '';
});

// Initials shown beside the first name (e.g. "Juan Dela Cruz" -> "J")
const initials = computed(() => {
    const first = displayFirstName.value?.charAt(0) ?? '';
    return (first).toUpperCase();
});

onMounted(() => {
    getDashboard();
    window.addEventListener('storage', onStorage);
});

onUnmounted(() => {
    window.removeEventListener('storage', onStorage);
});

// Wipe the saved session (storage + shared state)
const clearSession = () => {
    localStorage.removeItem('token');
    localStorage.removeItem('first_name');

    session.first_name = '';
    session.lastChecked = 0;
};

// Another tab logged out or changed the password: the shared token is gone
const onStorage = (e) => {
    if (e.key === 'token' && !e.newValue) {
        clearSession();
        router.replace('/');
    }
};

// Check whether the token is still valid (skipped if verified recently)
const getDashboard = async () => {
    const token = localStorage.getItem('token');

    if (!token) {
        router.replace('/');
        return;
    }

    // Already verified recently, so skip the network call
    if (Date.now() - session.lastChecked < RECHECK_MS) return;
    session.lastChecked = Date.now();

    try {
        const response = await fetch('/api/dashboard', {
            headers: {
                'Authorization': `Bearer ${token}`,
                'Accept': 'application/json'
            }
        });

        if (response.status === 401 || response.status === 403) {
            forceLogout();
            return;
        }

        if (!response.ok) {
            throw new Error('Unable to verify session.');
        }

        const data = await response.json();

        if (!data.first_name) {
            forceLogout();
            return;
        }

        session.first_name = data.first_name;
        localStorage.setItem('first_name', data.first_name);

    } catch (error) {
        session.lastChecked = 0; // allow a retry on the next page
        console.error('Session check failed:', error);
    }
};

// Clear expired session
const forceLogout = () => {
    clearSession();
    alert('Your session has ended. Please log in again.');
    router.replace('/');
};

const masterfileLinks = [
    { text: "Category", href: "/masterfile/category" },
    { text: "Company", href: "/masterfile/company" },
    { text: "Department", href: "/masterfile/department" },
    { text: "Employee", href: "/masterfile/employee" },
    { text: "Enduse", href: "/masterfile/enduse" },
    { text: "Items", href: "/masterfile/items" },
    // { text: "Location PR", href: "/masterfile/location_pr" },
    { text: "Purpose", href: "/masterfile/purpose" },
    { text: "Qualifier", href: "/masterfile/qualifier" },
    { text: "UOM", href: "/masterfile/uom" },
    // { text: "Users", href: "/masterfile/users" },
    { text: "Signatories", href: "/masterfile/signatories" },
];

function toggleMasterfile() {
    masterfileOpen.value = !masterfileOpen.value;

    if (masterfileOpen.value) {
        profileOpen.value = false;
    }
}

function toggleProfile() {
    profileOpen.value = !profileOpen.value;

    if (profileOpen.value) {
        masterfileOpen.value = false;
    }
}

// Detect click outside
function useClickOutside(elRef, callback) {
    const handler = (e) => {
        if (elRef.value && !elRef.value.contains(e.target)) {
            callback();
        }
    };

    onMounted(() => document.addEventListener("click", handler));
    onUnmounted(() => document.removeEventListener("click", handler));
}

useClickOutside(masterfileRef, () => {
    masterfileOpen.value = false;
});

useClickOutside(profileRef, () => {
    profileOpen.value = false;
});

// ===== CHANGE PASSWORD MODAL =====
const passwordModalOpen = ref(false);
const passwordLoading = ref(false);
const passwordMessage = ref('');
const passwordSuccess = ref(false);
const passwordDone = ref(false); // true after a successful update: shows the "Go to Login" screen
const showPw = reactive({ current: false, new: false, confirm: false });

const passwordForm = reactive({
    current_password: '',
    new_password: '',
    new_password_confirmation: '',
});

// Current password status: 'idle' | 'checking' | 'valid' | 'invalid' | 'error'
const currentStatus = ref('idle');
let currentTimer = null;
let currentRequestId = 0;
let currentAbort = null;
let lastCheckedValue = null;

const IDLE_MS = 700; // fallback check if the user stops typing

// Real-time rules for the new password
const newRules = computed(() => [
    {
        label: 'At least 8 characters',
        ok: passwordForm.new_password.length >= 8,
    },
    {
        label: 'Different from the current password',
        ok: passwordForm.new_password.length > 0
            && passwordForm.new_password !== passwordForm.current_password,
    },
]);

const confirmTyped = computed(() => passwordForm.new_password_confirmation.length > 0);
const passwordsMatch = computed(() =>
    confirmTyped.value && passwordForm.new_password === passwordForm.new_password_confirmation
);

const canSubmit = computed(() =>
    currentStatus.value === 'valid'
    && newRules.value.every(rule => rule.ok)
    && passwordsMatch.value
    && !passwordLoading.value
);

// While typing: cancel anything in flight and wait for a pause
watch(() => passwordForm.current_password, (value) => {
    clearTimeout(currentTimer);
    currentAbort?.abort();
    currentRequestId++;
    lastCheckedValue = null;
    currentStatus.value = 'idle';

    if (!value) return;

    currentTimer = setTimeout(checkCurrentPassword, IDLE_MS);
});

// Runs on blur (immediately) or after the idle pause, whichever comes first
const checkCurrentPassword = async () => {
    const value = passwordForm.current_password;

    // Nothing typed, or this exact value was already checked
    if (!value || value === lastCheckedValue) return;

    clearTimeout(currentTimer);
    lastCheckedValue = value;

    currentAbort?.abort();
    currentAbort = new AbortController();

    const requestId = ++currentRequestId;
    currentStatus.value = 'checking';

    try {
        const response = await fetch('/api/check_current_password', {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${localStorage.getItem('token')}`,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ current_password: value }),
            signal: currentAbort.signal,
        });

        if (response.status === 401) {
            forceLogout();
            return;
        }

        // Ignore answers for text the user has already changed
        if (requestId !== currentRequestId) return;

        if (!response.ok) {
            lastCheckedValue = null; // allow a retry
            currentStatus.value = 'error';
            return;
        }

        const data = await response.json();
        currentStatus.value = data.valid ? 'valid' : 'invalid';

    } catch (error) {
        if (error.name === 'AbortError') return;
        if (requestId === currentRequestId) {
            lastCheckedValue = null;
            currentStatus.value = 'error';
        }
    }
};

const openPasswordModal = () => {
    clearTimeout(currentTimer);
    currentAbort?.abort();
    currentRequestId++;
    lastCheckedValue = null;

    passwordForm.current_password = '';
    passwordForm.new_password = '';
    passwordForm.new_password_confirmation = '';
    currentStatus.value = 'idle';
    passwordMessage.value = '';
    passwordSuccess.value = false;
    passwordDone.value = false;
    showPw.current = showPw.new = showPw.confirm = false;

    profileOpen.value = false;
    mobileMenuOpen.value = false;
    passwordModalOpen.value = true;
};

const goToLogin = () => {
    passwordModalOpen.value = false;
    router.replace('/');
};

const closePasswordModal = () => {
    if (passwordLoading.value) return;
    clearTimeout(currentTimer);
    currentAbort?.abort();

    // After a successful change the user is already signed out, so closing means going to login
    if (passwordDone.value) {
        goToLogin();
        return;
    }

    passwordModalOpen.value = false;
};

const submitPasswordChange = async () => {
    if (!canSubmit.value) return;

    passwordMessage.value = '';
    passwordSuccess.value = false;
    passwordLoading.value = true;

    try {
        const response = await fetch('/api/update_password', {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${localStorage.getItem('token')}`,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(passwordForm),
        });

        if (response.status === 401) {
            forceLogout();
            return;
        }

        const data = await response.json();

        if (!response.ok) {
            passwordMessage.value = data.message || 'Unable to change password.';
            if (response.status === 422) currentStatus.value = 'invalid';
            return;
        }

        passwordSuccess.value = true;
        passwordMessage.value = data.message;
        passwordDone.value = true;

        // The server already deleted every token. Removing it here also signs out the other tabs instantly.
        clearSession();

    } catch (error) {
        console.error('Change password failed:', error);
        passwordMessage.value = 'An error occurred. Please try again.';
    } finally {
        passwordLoading.value = false;
    }
};

// LOGOUT
const logout = async () => {
    if (loading.value) return;

    loading.value = true;
    mobileMenuOpen.value = false;
    profileOpen.value = false;

    try {
        const token = localStorage.getItem('token');

        if (token) {
            await fetch('/api/logout', {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${token}`,
                    'Accept': 'application/json'
                }
            });
        }

    } catch (error) {
        console.error('Logout error:', error);

    } finally {
        clearSession();
        loading.value = false;
        router.replace('/');
    }
};
</script>

<template>
	<div class="text-gray-800 min-h-screen flex flex-col">
		<!-- Header -->
		<header class="fixed top-0 w-full z-50 bg-gradient-to-bl from-blue-950 to-blue-900 border-b border-blue-200/60 shadow-sm">
			<div class="max-w-7xl mx-auto px-6 lg:px-10 py-3 flex justify-between items-center">
				<!-- Logo -->
				<div class="text-2xl font-extrabold bg-white bg-clip-text text-transparent">
					PRMS
				</div>

				<!-- Desktop Menu -->
				<nav class="hidden md:flex items-center space-x-1 text-sm font-medium">
					<RouterLink
						to="/create_pr"
						class="px-3 py-2 rounded-lg text-white hover:text-gray-900 hover:bg-gray-100 transition-all duration-200"
					>
						Dashboard
					</RouterLink>
					<RouterLink
						to="/pr_list"
						class="px-3 py-2 rounded-lg text-white hover:text-gray-900 hover:bg-gray-100 transition-all duration-200"
					>
						PR List
					</RouterLink>

					<!-- Masterfile Dropdown -->
					<div class="relative" ref="masterfileRef">
						<button
							@click.stop="toggleMasterfile"
							class="flex items-center gap-1 px-3 py-2 rounded-lg text-white hover:text-gray-900 hover:bg-gray-100 transition-all duration-200"
						>
							<span>Masterfile</span>
							<svg
								class="w-4 h-4 transition-transform duration-200"
								:class="{ 'rotate-180': masterfileOpen }"
								fill="none"
								stroke="currentColor"
								stroke-width="2"
								viewBox="0 0 24 24"
							>
								<path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
							</svg>
						</button>

						<transition name="fade-slide">
							<div
								v-if="masterfileOpen"
								@click.stop
								class="absolute left-0 mt-2 w-52 bg-white py-2 rounded-xl shadow-xl border border-gray-100 overflow-hidden animate-fadeIn"
							>
								<RouterLink
									v-for="item in masterfileLinks"
									:key="item.text"
									:to="item.href"
									@click="masterfileOpen = false"
									class="block px-4 py-2 text-gray-700 hover:bg-gray-100 transition-all"
								>
									{{ item.text }}
								</RouterLink>
							</div>
						</transition>
					</div>

					<!-- Profile Dropdown -->
					<div class="relative ml-4" ref="profileRef">
						<button
							@click.stop="toggleProfile"
							class="group flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-gray-100 transition-all text-white hover:text-gray-900"
						>
							<span
								class="flex items-center justify-center w-8 h-8 rounded-full bg-white/20 group-hover:bg-blue-900/10 text-xs font-bold tracking-wide transition-all"
							>
								{{ initials }}
							</span>
							<span class="font-semibold">{{ displayFirstName }}</span>
							<svg
								class="w-4 h-4 transition-transform duration-200"
								:class="{ 'rotate-180': profileOpen }"
								fill="none"
								stroke="currentColor"
								stroke-width="2"
								viewBox="0 0 24 24"
							>
								<path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
							</svg>
						</button>

						<transition name="fade-slide">
							<div
								v-if="profileOpen"
								@click.stop
								class="absolute right-0 mt-2 w-48 py-2 bg-white border border-gray-100 rounded-xl shadow-xl overflow-hidden animate-fadeIn"
							>
								<button
									type="button"
									@click="openPasswordModal"
									class="block w-full text-left px-4 py-2 text-gray-700 hover:bg-gray-100 transition-all"
								>
									Change Password
								</button>
								<a href="#" @click.prevent="logout" class="block px-4 py-2 text-red-600 hover:bg-gray-100 transition-all">Logout</a>
							</div>
						</transition>
					</div>
				</nav>

				<!-- Mobile Menu Toggle -->
				<button
					@click="mobileMenuOpen = !mobileMenuOpen"
					class="md:hidden flex items-center justify-center p-2 rounded-lg hover:bg-gray-100 transition-all"
				>
					<svg
						v-if="!mobileMenuOpen"
						xmlns="http://www.w3.org/2000/svg"
						class="w-6 h-6 text-gray-700"
						fill="none"
						viewBox="0 0 24 24"
						stroke="currentColor"
					>
						<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
							d="M4 6h16M4 12h16M4 18h16" />
					</svg>
					<svg
						v-else
						xmlns="http://www.w3.org/2000/svg"
						class="w-6 h-6 text-gray-700"
						fill="none"
						viewBox="0 0 24 24"
						stroke="currentColor"
					>
						<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
							d="M6 18L18 6M6 6l12 12" />
					</svg>
				</button>
			</div>

			<!-- Mobile Menu -->
			<transition name="fade-slide">
				<div
					v-if="mobileMenuOpen"
					class="md:hidden bg-white border-t border-gray-100 shadow-inner px-6 py-3 animate-slideDown"
				>
					<nav class="flex flex-col space-y-2 text-sm">
						<RouterLink to="/create_pr" @click="mobileMenuOpen = false" class="py-2 text-gray-700 hover:text-blue-600">Dashboard</RouterLink>
						<RouterLink to="/pr_list" @click="mobileMenuOpen = false" class="py-2 text-gray-700 hover:text-blue-600">PR List</RouterLink>
						<a href="#" class="py-2 text-gray-700 hover:text-blue-600">Settings</a>
						<a href="#" @click.prevent="openPasswordModal" class="py-2 text-gray-700 hover:text-blue-600">Change Password</a>
						<a href="#" class="py-2 text-red-600 hover:text-red-700" @click.prevent="logout">Logout</a>
					</nav>
				</div>
			</transition>
		</header>

		<!-- Page Content -->
		<main
			class="pt-20 flex-1 relative overflow-hidden bg-gray-100 animated-bg
					bg-[radial-gradient(circle,rgba(0,128,255,0.15)_1px,transparent_1px)]
					bg-[size:24px_24px]"
		>
			<div class="relative z-10">
				<slot />
			</div>
		</main>

		<!-- Change Password Modal -->
		<transition name="fade-slide">
			<div
				v-if="passwordModalOpen"
				class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4"
				@click.self="closePasswordModal"
			>
				<div class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-6">
					<div class="flex items-center justify-between mb-4">
						<h3 class="text-xl font-bold text-gray-800">Change Password</h3>
						<button type="button" @click="closePasswordModal" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
					</div>

					<div
						v-if="passwordMessage && !passwordDone"
						class="mb-4 p-3 text-sm rounded-lg border"
						:class="passwordSuccess
							? 'text-green-800 bg-green-50 border-green-200'
							: 'text-red-800 bg-red-50 border-red-200'"
					>
						{{ passwordMessage }}
					</div>

					<form v-if="!passwordDone" @submit.prevent="submitPasswordChange" class="space-y-4">
						<!-- Current password -->
						<div>
							<label class="text-sm font-semibold text-gray-600">Current Password</label>
							<div class="relative mt-1">
								<input
									v-model="passwordForm.current_password"
									@blur="checkCurrentPassword"
									:type="showPw.current ? 'text' : 'password'"
									autocomplete="current-password"
									class="w-full px-3 py-2 pr-16 rounded-lg border outline-none focus:ring-2"
									:class="{
										'border-gray-300 focus:ring-blue-500 focus:border-blue-500': currentStatus === 'idle' || currentStatus === 'checking' || currentStatus === 'error',
										'border-green-500 focus:ring-green-500': currentStatus === 'valid',
										'border-red-500 focus:ring-red-500': currentStatus === 'invalid'
									}"
								/>
								<button type="button" @click="showPw.current = !showPw.current"
									class="absolute inset-y-0 right-3 text-xs text-gray-500 hover:text-gray-700">
									{{ showPw.current ? 'Hide' : 'Show' }}
								</button>
							</div>
							<p v-if="currentStatus === 'checking'" class="text-xs text-gray-400 mt-1">Checking...</p>
							<p v-else-if="currentStatus === 'valid'" class="text-xs text-green-600 mt-1">Current password is correct.</p>
							<p v-else-if="currentStatus === 'invalid'" class="text-xs text-red-600 mt-1">Current password is incorrect.</p>
							<p v-else-if="currentStatus === 'error'" class="text-xs text-red-600 mt-1">Could not verify right now. Wait a moment and retype.</p>
						</div>

						<!-- New password -->
						<div>
							<label class="text-sm font-semibold text-gray-600">New Password</label>
							<div class="relative mt-1">
								<input
									v-model="passwordForm.new_password"
									:type="showPw.new ? 'text' : 'password'"
									autocomplete="new-password"
									class="w-full px-3 py-2 pr-16 rounded-lg border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
								/>
								<button type="button" @click="showPw.new = !showPw.new"
									class="absolute inset-y-0 right-3 text-xs text-gray-500 hover:text-gray-700">
									{{ showPw.new ? 'Hide' : 'Show' }}
								</button>
							</div>
							<ul class="mt-1 space-y-0.5">
								<li
									v-for="rule in newRules"
									:key="rule.label"
									class="text-xs flex items-center gap-1"
									:class="rule.ok ? 'text-green-600' : 'text-gray-400'"
								>
									<span>{{ rule.ok ? '&#10003;' : '&#9675;' }}</span>
									<span>{{ rule.label }}</span>
								</li>
							</ul>
						</div>

						<!-- Re-enter new password -->
						<div>
							<label class="text-sm font-semibold text-gray-600">Re-enter New Password</label>
							<div class="relative mt-1">
								<input
									v-model="passwordForm.new_password_confirmation"
									:type="showPw.confirm ? 'text' : 'password'"
									autocomplete="new-password"
									class="w-full px-3 py-2 pr-16 rounded-lg border outline-none focus:ring-2"
									:class="{
										'border-gray-300 focus:ring-blue-500 focus:border-blue-500': !confirmTyped,
										'border-green-500 focus:ring-green-500': confirmTyped && passwordsMatch,
										'border-red-500 focus:ring-red-500': confirmTyped && !passwordsMatch
									}"
								/>
								<button type="button" @click="showPw.confirm = !showPw.confirm"
									class="absolute inset-y-0 right-3 text-xs text-gray-500 hover:text-gray-700">
									{{ showPw.confirm ? 'Hide' : 'Show' }}
								</button>
							</div>
							<p v-if="confirmTyped && passwordsMatch" class="text-xs text-green-600 mt-1">Passwords match.</p>
							<p v-else-if="confirmTyped" class="text-xs text-red-600 mt-1">Passwords do not match.</p>
						</div>

						<div class="flex justify-end gap-2 pt-2">
							<button type="button" @click="closePasswordModal"
								class="px-4 py-2 rounded-lg bg-gray-200 text-gray-700 hover:bg-gray-300">
								Cancel
							</button>
							<button type="submit" :disabled="!canSubmit"
								class="px-4 py-2 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 disabled:bg-blue-300 disabled:cursor-not-allowed">
								{{ passwordLoading ? 'Saving...' : 'Update Password' }}
							</button>
						</div>
					</form>

					<!-- Shown after the password is updated -->
					<div v-else class="text-center py-2">
						<div class="mx-auto mb-3 flex items-center justify-center w-12 h-12 rounded-full bg-green-100 text-green-600 text-2xl">
							&#10003;
						</div>
						<h4 class="text-lg font-bold text-gray-800">Password updated</h4>
						<p class="text-sm text-gray-500 mt-1">
							For your security, all open tabs and devices have been logged out automatically.
							Please log in again with your new password.
						</p>

						<div class="flex justify-center mt-5">
							<button
								type="button"
								@click="goToLogin"
								class="px-5 py-2 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700"
							>
								Go to Login
							</button>
						</div>
					</div>
				</div>
			</div>
		</transition>
	</div>
</template>

<style scoped>
.fade-slide-enter-active,
.fade-slide-leave-active {
  transition: all 0.25s ease;
}
.fade-slide-enter-from {
  opacity: 0;
  transform: translateY(-5px);
}
.fade-slide-leave-to {
  opacity: 0;
  transform: translateY(-5px);
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(-8px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
.animate-fadeIn {
  animation: fadeIn 0.25s ease;
}

@keyframes slideDown {
  from {
    opacity: 0;
    transform: translateY(-10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
.animate-slideDown {
  animation: slideDown 0.3s ease;
}
</style>