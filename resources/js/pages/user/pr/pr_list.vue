<script setup>
import { ref, reactive, watch, onMounted } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, EyeIcon, PencilSquareIcon, XCircleIcon, ChevronUpIcon, ChevronDownIcon, ChevronUpDownIcon } from '@heroicons/vue/24/solid';
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";

const authHeaders = () => ({ Authorization: `Bearer ${localStorage.getItem('token')}` });

// ===== TABLE (search, status filter, sorting, paging) =====
const items = ref([]), loading = ref(false);
const search = ref(''), status = ref(''), page = ref(1), perPage = ref(10), total = ref(0), lastPage = ref(1);
const sort = reactive({ by: 'date_prepared', dir: 'desc' });

const statuses = [
	{ value: '', label: 'All' },
	{ value: 'Draft', label: 'Draft' },
	{ value: 'Saved', label: 'Saved' },
	{ value: 'Cancelled', label: 'Cancelled' },
];
const columns = [
	{ key: 'date_prepared', label: 'Date' },
	{ key: 'pr_no', label: 'PR No' },
	{ key: 'department_name', label: 'Department' },
	{ key: 'purpose_name', label: 'Purpose' },
	{ key: 'enduse_name', label: 'End Use' },
	{ key: 'status', label: 'Status' },
];

let seq = 0;
const fetchData = async () => {
	const current = ++seq;
	loading.value = true;
	try {
		const { data } = await axios.get('/api/prs', {
			headers: authHeaders(),
			params: { search: search.value, status: status.value, sort_by: sort.by, sort_dir: sort.dir, page: page.value, per_page: perPage.value },
		});
		if (current !== seq) return; // a newer request replaced this one
		items.value = data.data;
		total.value = data.total;
		lastPage.value = data.last_page;
		if (page.value > data.last_page) page.value = data.last_page;
	} catch (err) {
		console.error(err);
	} finally {
		if (current === seq) loading.value = false;
	}
};

// go back to page 1 when the list changes, otherwise just reload
const reload = () => page.value === 1 ? fetchData() : (page.value = 1);
let timer = null;
watch(search, () => { clearTimeout(timer); timer = setTimeout(reload, 300); });
watch([status, perPage], reload);
watch(page, fetchData);
onMounted(fetchData);

const sortBy = (key) => {
	sort.dir = sort.by === key && sort.dir === 'asc' ? 'desc' : 'asc';
	sort.by = key;
	reload();
};

const isDraft = (pr) => pr.status === 'Draft';
// the Cancel button shows only on the logged-in user's own PRs
const currentUserId = ref(null);
onMounted(async () => {
	try {
		const res = await axios.get('/api/pr-current-user', { headers: authHeaders() });
		currentUserId.value = res.data.data.id;
	} catch (err) { console.error(err); }
});
const canCancel = (pr) => ['Draft', 'Saved'].includes(pr.status) && pr.user_id == currentUserId.value;
// your own draft opens in the PR form; everything else opens in print view
// others can only view a draft
const canEdit = (pr) => isDraft(pr) && pr.user_id == currentUserId.value;
const openUrl = (pr) => canEdit(pr) ? `/create_pr?edit=${pr.id}` : `/print_pr/${pr.id}`;
const statusClass = (s) => ({ Draft: 'bg-yellow-100 text-yellow-800', Cancelled: 'bg-red-100 text-red-800' })[s] ?? 'bg-green-100 text-green-800';

// ===== CANCEL =====
const cancelTarget = ref(null), cancelReason = ref(''), cancelling = ref(false);
const openCancel = (pr) => { cancelTarget.value = pr; cancelReason.value = ''; };

const cancelPR = async () => {
	if (!cancelReason.value.trim() || cancelling.value) return;
	cancelling.value = true;
	try {
		await axios.post(`/api/pr/${cancelTarget.value.id}/cancel`, { reason: cancelReason.value.trim() }, { headers: authHeaders() });
		cancelTarget.value = null;
		await fetchData();
	} catch (err) {
		alert(err.response?.data?.message || 'Failed to cancel PR');
	} finally {
		cancelling.value = false;
	}
};
</script>

<template>
	<navigation>
		<section class="items-center justify-center py-8">
			<div class="bg-white rounded-lg shadow-lg max-w-6xl mx-auto">
				<div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between flex-wrap gap-4">
					<div class="flex flex-wrap items-center gap-4">
						<h2 class="text-2xl font-bold text-gray-600">PR List</h2>
						<div class="flex flex-wrap gap-2">
							<button
								v-for="s in statuses" :key="s.value" type="button" @click="status = s.value" :aria-pressed="status === s.value"
								class="px-3 py-1 rounded-full text-sm border"
								:class="status === s.value ? 'bg-blue-600 text-white border-blue-600' : 'text-gray-600 hover:bg-gray-100'"
							>{{ s.label }}</button>
						</div>
					</div>
					<div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
						<div class="flex-1 sm:flex-none w-full sm:w-96">
							<searchbox v-model="search" />
						</div>
						<a href="/create_pr" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
							<PlusIcon class="w-4 h-4" /> Create PR
						</a>
					</div>
				</div>

				<div class="border-b">
					<pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total" @update:page="page = $event" @update:perPage="perPage = $event" />
				</div>

				<div class="overflow-x-auto">
					<table class="min-w-full text-sm text-left">
						<thead class="bg-gray-100">
							<tr class="text-gray-600 uppercase text-xs tracking-wide">
								<th v-for="col in columns" :key="col.key" class="px-6 py-3" :aria-sort="sort.by === col.key ? (sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'">
									<button type="button" class="inline-flex items-center gap-1 uppercase font-bold" @click="sortBy(col.key)">
										{{ col.label }}
										<ChevronUpDownIcon v-if="sort.by !== col.key" class="size-3 text-gray-400" />
										<ChevronUpIcon v-else-if="sort.dir === 'asc'" class="size-3" />
										<ChevronDownIcon v-else class="size-3" />
									</button>
								</th>
								<th class="px-6 py-3 w-1"><div class="flex justify-center"><Bars3Icon class="size-4" /></div></th>
							</tr>
						</thead>
						<tbody class="divide-y">
							<tr v-for="pr in items" :key="pr.id" class="transition hover:bg-gray-50">
								<td class="px-6 py-2">{{ pr.date_prepared }}</td>
								<td class="px-6 py-2 font-medium"><a :href="openUrl(pr)" class="hover:underline">{{ pr.pr_no }}</a></td>
								<td class="px-6 py-2">{{ pr.department_name }}</td>
								<td class="px-6 py-2">{{ pr.purpose_name }}</td>
								<td class="px-6 py-2">{{ pr.enduse_name }}</td>
								<td class="px-6 py-2">
									<span class="rounded px-2 py-0.5 text-xs font-medium" :class="statusClass(pr.status)" :title="pr.cancelled_reason || ''">{{ pr.status }}</span>
								</td>
								<td class="px-6 py-2">
									<div class="flex justify-center gap-1">
										<a :href="openUrl(pr)" class="p-2 rounded-md" :class="canEdit(pr) ? 'text-yellow-600 hover:bg-yellow-50' : 'text-blue-600 hover:bg-blue-50'" :title="canEdit(pr) ? 'Continue draft' : 'View'">
											<PencilSquareIcon v-if="canEdit(pr)" class="w-4 h-4" />
											<EyeIcon v-else class="w-4 h-4" />
										</a>
										<button v-if="canCancel(pr)" type="button" @click="openCancel(pr)" class="p-2 rounded-md text-red-600 hover:bg-red-50" title="Cancel PR" aria-label="Cancel PR">
											<XCircleIcon class="w-4 h-4" />
										</button>
									</div>
								</td>
							</tr>
							<tr v-if="loading && !items.length">
								<td colspan="7" class="py-10 text-center text-gray-500">Loading...</td>
							</tr>
							<tr v-else-if="!items.length">
								<td colspan="7" class="py-10 text-center text-gray-500">No PR records found.</td>
							</tr>
						</tbody>
					</table>
				</div>

				<div class="border-t">
					<pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total" @update:page="page = $event" @update:perPage="perPage = $event" />
				</div>
			</div>

			<div v-if="cancelTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="cancelTarget = null">
				<div role="dialog" aria-modal="true" class="bg-white rounded-xl shadow-2xl w-full max-w-md p-5 text-sm space-y-3">
					<h3 class="font-bold text-base">Cancel {{ cancelTarget.pr_no }}?</h3>
					<textarea v-model="cancelReason" rows="3" maxlength="255" placeholder="Reason (required)" class="w-full border rounded p-2 outline-none focus:border-blue-500"></textarea>
					<div class="flex justify-end gap-2">
						<button type="button" @click="cancelTarget = null" class="px-4 py-2 border rounded-lg">Back</button>
						<button type="button" @click="cancelPR" :disabled="!cancelReason.trim() || cancelling" class="px-4 py-2 rounded-lg bg-red-600 text-white disabled:opacity-50">{{ cancelling ? 'Cancelling...' : 'Cancel PR' }}</button>
					</div>
				</div>
			</div>
		</section>
	</navigation>
</template>