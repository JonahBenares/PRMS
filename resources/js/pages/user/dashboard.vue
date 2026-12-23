<script setup>
import { ref, reactive, computed, onMounted, watch, nextTick, onUnmounted } from "vue";
import { PlusIcon, XMarkIcon, EyeIcon, ArrowPathIcon, TrashIcon, PhotoIcon, ArrowUturnLeftIcon, ChevronLeftIcon, ChevronRightIcon } from "@heroicons/vue/24/solid";
import navigation from "@/components/layouts/navigation.vue";
import pageCard from "@/components/card.vue";
import searchselect from "@/composables/searchselect.vue";
import axios from "axios";
import { useRouter, useRoute } from 'vue-router';

const router = useRouter();
const editId = useRoute().query.edit || null; // /create_pr?edit=ID opens an existing PR
const prStatus = ref('');
const hydrating = ref(false);
const savedSignatories = ref(null); // filled only when editing
const cancelledReason = ref(""), askCancel = ref(false), cancelReason = ref(""), cancelling = ref(false);
const isCancelled = computed(() => prStatus.value === 'Cancelled');
const authHeaders = () => ({ Authorization: `Bearer ${localStorage.getItem('token')}` });

// ===== HEAD =====
const companies = ref([]), departments = ref([]), requestors = ref([]);
const urgencies = ref([]), purposes = ref([]), enduses = ref([]);
const selectedCompanyId = ref(""), selectedLocationId = ref(""), selectedDepartmentId = ref("");
const selectedRequestorId = ref(""), selectedUrgencyId = ref("");
const selectedPurposeId = ref(""), selectedEnduseId = ref("");
const prNumber = ref(""), datePrepared = ref(""), notes = ref("");

const locations = computed(() => companies.value.find(c => c.id === selectedCompanyId.value)?.companylocation ?? []);
const departmentCode = computed(() => departments.value.find(d => d.id === selectedDepartmentId.value)?.department_code ?? "");
const headComplete = computed(() => [selectedCompanyId, selectedLocationId, selectedDepartmentId, selectedRequestorId,
	selectedUrgencyId, selectedPurposeId, selectedEnduseId].every(r => r.value));
const departmentOptions = computed(() => departments.value.filter(d =>
	d.company_id === selectedCompanyId.value && d.company_location_id === selectedLocationId.value));
const checkDepartment = () => {
	if (!departmentOptions.value.some(d => d.id === selectedDepartmentId.value)) selectedDepartmentId.value = "";
};

const fetchList = async (url, target) => {
	try { target.value = (await axios.get(url)).data.data; } catch (err) { console.error(err); }
};

watch(selectedCompanyId, () => {
	if (hydrating.value) return;
	selectedLocationId.value = locations.value.length === 1 ? locations.value[0].id : "";
});
watch(selectedLocationId, () => { if (!hydrating.value) checkDepartment(); });

watch([selectedCompanyId, selectedLocationId, selectedDepartmentId], async ([company, location, department]) => {
	prNumber.value = "";
	if (!company || !location || !department) return;
	try {
		const res = await axios.get('/api/pr-next-series', {
			params: { company_id: company, company_location_id: location, department_id: department, pr_id: editId }
		});
		prNumber.value = res.data.pr_number;
	} catch (err) { console.error(err); }
});

// ===== SIGNATORIES =====
const currentUser = ref(null);
const isAdmin = ref(false);
const signatories = ref([]);
const isPreparedBy = (s) => s.signatory_name?.trim().toLowerCase().startsWith('prepared by');

const preparedByRow = (source = {}) => ({
	order_no: 1,
	signatory_name: source.signatory_name ?? 'Prepared by',
	options: currentUser.value ? [currentUser.value] : [],
	employee_ids: currentUser.value ? [currentUser.value.id] : [],
});

const fetchCurrentUser = async () => {
	try {
		const res = await axios.get('/api/pr-current-user', { headers: authHeaders() });
		currentUser.value = res.data.data;
		isAdmin.value = !!res.data.data.is_admin;
		if (signatories.value.length) signatories.value[0] = preparedByRow(signatories.value[0]);
	} catch (err) { console.error(err); }
};

watch([selectedCompanyId, selectedLocationId], async ([company, location]) => {
	signatories.value = [];
	if (!company || !location) return;
	try {
		const res = await axios.get('/api/pr-signatories', {
			params: { company_id: company, company_location_id: location }, headers: authHeaders(),
		});
		if (company !== selectedCompanyId.value || location !== selectedLocationId.value) return;

		currentUser.value = res.data.current_user ?? currentUser.value;
		const list = res.data.data;
		const saved = savedSignatories.value;
		const others = list.filter(s => !isPreparedBy(s)).map((s, i) => {
			const options = [...(s.employees ?? [])];
			let ids = [...(s.default_employee_ids ?? [])];
			if (saved) {
				const mine = saved.filter(x => x.signatory_name === s.signatory_name && x.employee_id);
				mine.forEach(x => {
					if (!options.some(e => e.id === x.employee_id)) {
						options.push({ id: x.employee_id, employee_name: x.employee_name, position: x.employee_position });
					}
				});
				ids = mine.map(x => x.employee_id);
			}
			return { order_no: i + 2, signatory_name: s.signatory_name, options, employee_ids: ids };
		});
		signatories.value = [preparedByRow(list.find(isPreparedBy)), ...others];
		savedSignatories.value = null;
	} catch (err) { console.error(err); }
});

const signatoriesPerRow = computed(() => {
	const total = signatories.value.length;
	return total <= 3 ? total : Math.ceil(total / 2);
});
const openSig = ref(null), sigSearch = ref("");
const selected = (sig) => sig.employee_ids.map(id => sig.options.find(e => e.id === id)).filter(Boolean);
const searchEmployees = (sig) => {
	const q = sigSearch.value.trim().toLowerCase();
	return sig.options.filter(e => (e.employee_name ?? "").toLowerCase().includes(q));
};
const toggleSig = (index) => {
	openSig.value = openSig.value === index ? null : index;
	sigSearch.value = "";
};
const toggleEmployee = (sig, id) => {
	sig.employee_ids = sig.employee_ids.includes(id)
		? sig.employee_ids.filter(x => x !== id)
		: [...sig.employee_ids, id];
};
const onSigFocusOut = (e) => {
	if (!e.currentTarget.contains(e.relatedTarget)) openSig.value = null;
};
const vFocus = { mounted: (el) => el.focus() };

// ===== ITEMS =====
const emptyVariant = () => ({
	variantId: null, itemName: "", pn: "", type: "", model: "", size: "", color: "",
	material: "", rating: "", otherSpecs: "", images: [], showPhoto: true, expanded: true, otherDescription: "",
});
const newRow = () => ({ id: Date.now() + Math.random(), qty: "", uom: "", searchQuery: "", whStock: "", dateNeeded: "", ...emptyVariant() });
const rows = ref([newRow()]);

const focusSearch = async (index) => {
	await nextTick();
	document.querySelector(`[data-row="${index}"]`)?.focus();
};
const addRow = () => { rows.value.push(newRow()); focusSearch(rows.value.length - 1); };
const removeRow = (index) => {
	closeSearch();
	closeUom();
	if (rows.value.length === 1) rows.value = [newRow()];
	else rows.value.splice(index, 1);
};
const changeItem = (index) => {
	const row = rows.value[index];
	Object.assign(row, newRow(), { id: row.id });
	search.results = [];
	focusSearch(index);
};
const isUsed = (variantId, except) => rows.value.some((r, i) => i !== except && r.variantId === variantId);
const setExpanded = (open) => rows.value.forEach(r => (r.expanded = open));

// ----- UOM dropdown -----
const uoms = ref([]);
const uomDrop = reactive({ row: null, el: null, q: '', active: 0, top: 0, bottom: null, left: 0, width: 0, maxHeight: 224 });

const uomResults = computed(() => {
	const q = uomDrop.q.trim().toLowerCase();
	return uoms.value.filter(u => (u.uom_name ?? '').toLowerCase().includes(q));
});
const openUom = (index, el) => {
	const rect = el.getBoundingClientRect();
	const below = window.innerHeight - rect.bottom - 16;
	const up = below < 160;
	const width = Math.max(rect.width, 140);
	Object.assign(uomDrop, {
		row: index, el, q: '', active: 0, width,
		left: Math.min(rect.left, window.innerWidth - width - 8),
		maxHeight: Math.min(224, up ? rect.top - 16 : below),
		top: up ? null : rect.bottom + 2,
		bottom: up ? window.innerHeight - rect.top + 2 : null,
	});
};
const closeUom = () => (uomDrop.row = null);
const typeUom = (e) => Object.assign(uomDrop, { q: e.target.value, active: 0 });
const moveUom = async (step) => {
	uomDrop.active = Math.max(0, Math.min(uomDrop.active + step, uomResults.value.length - 1));
	await nextTick();
	document.querySelector('[data-uom-active="true"]')?.scrollIntoView({ block: 'nearest' });
};
const pickUom = (uom) => {
	if (!uom || uomDrop.row === null) return;
	rows.value[uomDrop.row].uom = uom.uom_name;
	uomDrop.el.blur();
};

// ----- item search -----
const search = reactive({ row: null, status: 'idle', results: [], active: 0, top: 0, left: 0, width: 0, maxHeight: 288 });
let searchTimer = null, searchSeq = 0;

const placeDropdown = (el) => {
	const rect = el.getBoundingClientRect();
	const width = Math.min(Math.max(rect.width, 380), window.innerWidth - 16);
	Object.assign(search, {
		top: rect.bottom + 2,
		left: Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)),
		width,
		maxHeight: Math.max(160, Math.min(288, window.innerHeight - rect.bottom - 16)),
	});
};
const runSearch = async (q) => {
	const seq = ++searchSeq;
	let results = [];
	try {
		results = (await axios.get('/api/pr-item-search', { params: { q }, headers: authHeaders() })).data.data;
	} catch (err) { console.error(err); }
	if (seq !== searchSeq) return;
	Object.assign(search, { results, status: 'done', active: 0 });
};
const openSearch = (index, el, delay) => {
	placeDropdown(el);
	Object.assign(search, { row: index, active: 0 });
	clearTimeout(searchTimer);
	const q = rows.value[index].searchQuery.trim();
	if (!q) {
		searchSeq++;
		Object.assign(search, { results: [], status: 'idle' });
		return;
	}
	search.status = 'loading';
	searchTimer = setTimeout(() => runSearch(q), delay);
};
const onSearchInput = (index, e) => {
	rows.value[index].searchQuery = e.target.value;
	openSearch(index, e.target, 300);
};
const closeSearch = () => {
	clearTimeout(searchTimer);
	searchSeq++;
	Object.assign(search, { row: null, status: 'idle' });
};
const moveActive = (step) => {
	if (search.results.length) search.active = Math.max(0, Math.min(search.active + step, search.results.length - 1));
};
const partNumbers = (v) => [v.part_no, v.part_no_semt, v.part_no_nkk, v.part_no_niigata]
	.map(x => String(x ?? '').trim()).filter(Boolean).join('/');
const selectVariant = (index, v) => {
	if (!v || isUsed(v.variant_id, index)) return;
	setExpanded(false);
	Object.assign(rows.value[index], emptyVariant(), {
		variantId: v.variant_id, searchQuery: "",
		itemName: v.item_description ?? "", pn: partNumbers(v),
		type: v.type ?? "", model: v.model ?? "", size: v.size ?? "", color: v.color ?? "",
		material: v.material ?? "", rating: v.rating ?? "", otherSpecs: v.other_specs ?? "",
		images: [0, 1, 2].map(i => ({ url: v.photos?.[i] ?? null, original: v.photos?.[i] ?? null, file: null, removed: false })),
	});
	search.results = [];
	closeSearch();
};

const onTableScroll = () => {
	closeSearch();
	uomDrop.el?.blur();
};

const resultDetails = (v) => [v.type, v.model, v.size, v.color, v.material, partNumbers(v) && `PN: ${partNumbers(v)}`].filter(Boolean).join(', ');
const specLines = (row) => [
	['Type', row.type], ['Model', row.model], ['Size', row.size], ['Color', row.color],
	['Material', row.material], ['Rating', row.rating], ['Other Specs', row.otherSpecs],
].filter(([, value]) => value && String(value).trim());

// ----- photos -----
const changed = (row) => row.images.some(p => p.file || p.removed);
const pickPhoto = (photo, e) => {
	const file = e.target.files[0];
	e.target.value = "";
	if (!file) return;
	if (file.size > 5 * 1024 * 1024) return alert('Photo must be 5MB or less');
	Object.assign(photo, { file, url: URL.createObjectURL(file), removed: false });
};
const removePhoto = (photo) => Object.assign(photo, { file: null, url: null, removed: !!photo.original });
const undoPhoto = (photo) => Object.assign(photo, { file: null, url: photo.original, removed: false });
const photoState = (p) => p.removed ? 'Removed' : p.file ? (p.original ? 'Replaced' : 'Added') : '';
const badge = (p) => ({ Removed: 'bg-red-600', Replaced: 'bg-amber-600', Added: 'bg-green-600' })[photoState(p)];

// photo viewer for one item
const viewer = reactive({ photos: [], index: 0, title: "" });
const viewPhoto = (row, photo) => {
	const photos = row.images.filter(p => p.url).map(p => p.url);
	Object.assign(viewer, { photos, index: photos.indexOf(photo.url), title: row.itemName });
};
const stepPhoto = (step) => (viewer.index = (viewer.index + step + viewer.photos.length) % viewer.photos.length);
const onKey = (e) => {
	if (viewer.photos.length) {
		if (e.key === 'Escape') viewer.photos = [];
		if (e.key === 'ArrowLeft') stepPhoto(-1);
		if (e.key === 'ArrowRight') stepPhoto(1);
	} else if (e.key === 'Escape') {
		askUpdate.value = false;
		askCancel.value = false;
	}
};
onMounted(() => window.addEventListener('keydown', onKey));
onUnmounted(() => window.removeEventListener('keydown', onKey));

// ===== LOAD AN EXISTING PR =====
const loadPR = async () => {
	hydrating.value = true;
	try {
		const res = await axios.get(`/api/pr/${editId}`, { headers: authHeaders() });
		const pr = res.data.data;

		// someone else's draft is view only
		if (pr.status === 'Draft' && pr.user_id != currentUser.value?.id) {
			router.replace(`/print_pr/${pr.id}`);
			return;
		}

		prStatus.value = pr.status;
		cancelledReason.value = pr.cancelled_reason ?? "";
		selectedCompanyId.value = pr.company_id || "";
		selectedLocationId.value = pr.company_location_id || "";
		selectedDepartmentId.value = pr.department_id || "";
		selectedRequestorId.value = pr.requestor_id || "";
		selectedUrgencyId.value = pr.qualifier_id || "";
		selectedPurposeId.value = pr.purpose_id || "";
		selectedEnduseId.value = pr.enduse_id || "";
		notes.value = pr.notes ?? "";
		savedSignatories.value = pr.pr_signatories ?? [];

		const rowsFromPR = (pr.pr_items ?? []).map(it => ({
			...newRow(),
			qty: it.qty, whStock: it.wh_stocks ?? "", dateNeeded: (it.date_needed ?? "").slice(0, 10),
			variantId: it.item_variant_id, itemName: it.item_description ?? "", pn: it.part_no ?? "", uom: it.uom ?? "",
			type: it.type ?? "", model: it.model ?? "", size: it.size ?? "", color: it.color ?? "",
			material: it.material ?? "", rating: it.rating ?? "", otherSpecs: it.other_specs ?? "",
			otherDescription: it.other_description ?? "",
			showPhoto: !(it.show_photo === 0 || it.show_photo === false),
			expanded: false,
			images: [0, 1, 2].map(i => ({ url: it.photo_urls?.[i] ?? null, original: it.photo_urls?.[i] ?? null, file: null, removed: false })),
		}));
		if (rowsFromPR.length) rows.value = rowsFromPR;

		await nextTick(); // let the watchers run while hydrating is still true
		checkDepartment();
	} catch (err) {
		console.error(err);
		alert('Failed to load the PR');
	} finally {
		hydrating.value = false;
	}
};

// ===== SAVE / CANCEL =====
const filledRows = computed(() => rows.value.filter(r => r.variantId));
const changedRows = computed(() => filledRows.value.filter(changed));
const qtyOk = (row) => Number(row.qty) > 0;
const canProceed = computed(() => !isCancelled.value && headComplete.value && filledRows.value.length > 0
	&& filledRows.value.every(r => qtyOk(r) && String(r.uom ?? "").trim()));
const canDraft = computed(() => !isCancelled.value
	&& !!(selectedCompanyId.value && selectedLocationId.value && selectedDepartmentId.value) && filledRows.value.every(qtyOk));
const askUpdate = ref(false);
const saving = ref(''); // '' | 'Saved' | 'Draft'

const proceed = () => {
	if (!canProceed.value) return;
	if (isAdmin.value && changedRows.value.length) askUpdate.value = true;
	else saveAndProceed(false, 'Saved');
};
const saveDraft = () => canDraft.value && saveAndProceed(false, 'Draft');

const saveAndProceed = async (updateItem, status = 'Saved') => {
	if (saving.value) return;
	saving.value = status;
	askUpdate.value = false;

	const form = new FormData();
	const add = (key, value) => form.append(key, value ?? '');

	Object.entries({
		pr_id: editId,
		company_id: selectedCompanyId.value, company_location_id: selectedLocationId.value,
		department_id: selectedDepartmentId.value, requestor_id: selectedRequestorId.value,
		qualifier_id: selectedUrgencyId.value, purpose_id: selectedPurposeId.value,
		enduse_id: selectedEnduseId.value, notes: notes.value, status,
	}).forEach(([k, v]) => add(k, v));

	filledRows.value.forEach((row, i) => {
		const p = `items[${i}]`;
		add(`${p}[item_variant_id]`, row.variantId);
		add(`${p}[qty]`, row.qty);
		add(`${p}[uom]`, row.uom);
		add(`${p}[other_description]`, row.otherDescription);
		add(`${p}[show_photo]`, row.showPhoto ? 1 : 0);
		add(`${p}[whStock]`, row.whStock);
		add(`${p}[dateNeeded]`, row.dateNeeded);
		add(`${p}[update_item]`, updateItem && changed(row) ? 1 : 0);
		row.images.forEach((photo, s) => {
			if (photo.file) form.append(`${p}[images][${s}]`, photo.file);
			if (photo.removed) add(`${p}[remove][${s}]`, 1);
		});
	});

	// one row per employee; empty signatories are kept only on drafts
	signatories.value
		.flatMap(s => (s.employee_ids.length ? s.employee_ids : status === 'Draft' ? [''] : [])
			.map(id => ({ order_no: s.order_no, signatory_name: s.signatory_name, employee_id: id })))
		.forEach((s, i) => Object.entries(s).forEach(([k, v]) => add(`signatories[${i}][${k}]`, v)));

	try {
		const res = await axios.post('/api/pr/save', form, { headers: authHeaders() });
		if (res.data.success) router.push(status === 'Draft' ? '/pr_list' : `/print_pr/${res.data.pr_id}`);
	} catch (err) {
		console.error(err);
		alert(err.response?.data?.message || 'Failed to save PR');
	} finally {
		saving.value = '';
	}
};

const cancelPR = async () => {
	if (!cancelReason.value.trim() || cancelling.value) return;
	cancelling.value = true;
	try {
		await axios.post(`/api/pr/${editId}/cancel`, { reason: cancelReason.value.trim() }, { headers: authHeaders() });
		router.push('/pr_list');
	} catch (err) {
		alert(err.response?.data?.message || 'Failed to cancel PR');
	} finally {
		cancelling.value = false;
	}
};

onMounted(async () => {
	datePrepared.value = new Date().toLocaleDateString('en-CA');
	await fetchCurrentUser();
	await Promise.all(Object.entries({ companies, departments, employees: requestors, urgencies, purposes, enduses, uoms })
		.map(([name, target]) => fetchList(`/api/pr-${name}`, target)));
	if (editId) await loadPR();
});
</script>

<template>
	<navigation>
		<pageCard>
			<div class="flex justify-start mb-2">
				<span class="w-2 bg-blue-700 mr-3 rounded"></span>
				<h2 class="text-xl font-bold">PR FORM</h2>
				<span v-if="editId" class="ml-3 self-center rounded px-2 py-0.5 text-xs font-medium" :class="isCancelled ? 'bg-red-100 text-red-800' : prStatus === 'Draft' ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800'">{{ isCancelled ? 'Cancelled' : `Editing ${prStatus}` }}</span>
				<span v-if="isCancelled" class="ml-2 self-center text-xs text-red-600">Reason: {{ cancelledReason }}</span>
			</div>

			<div class="pr-head grid grid-cols-[7rem_1fr_7rem_1fr] items-center gap-x-3 gap-y-1 text-sm">
				<span class="text-gray-500">Company</span>
				<div><searchselect v-model="selectedCompanyId" :options="companies" label-key="company_name" placeholder="Select Company" /></div>
				<span class="text-gray-500">Department</span>
				<div><searchselect v-model="selectedDepartmentId" :options="departmentOptions" label-key="department_name" placeholder="Select Department" :disabled="!selectedLocationId" /></div>
				<span class="text-gray-500">Location</span>
				<div><searchselect v-model="selectedLocationId" :options="locations" label-key="location" placeholder="Select Location" :disabled="!selectedCompanyId" /></div>
				<span class="text-gray-500">Department Code</span>
				<input type="text" :value="departmentCode" disabled class="w-full border rounded py-1 px-2 bg-gray-100" />
				<span class="text-gray-500">PR No</span>
				<input type="text" :value="prNumber" disabled class="w-full border rounded py-1 px-2 bg-gray-100" />
				<span class="text-gray-500">Requestor</span>
				<div><searchselect v-model="selectedRequestorId" :options="requestors" label-key="employee_name" placeholder="Select Requestor" /></div>
				<span class="text-gray-500">Date Prepared</span>
				<input type="date" :value="datePrepared" disabled class="w-full border rounded py-1 px-2 bg-gray-100" />
				<span class="text-gray-500">Urgency</span>
				<div><searchselect v-model="selectedUrgencyId" :options="urgencies" label-key="qualifier_name" placeholder="Select Urgency" /></div>
				<span class="text-gray-500">Purpose</span>
				<div class="col-span-3"><searchselect v-model="selectedPurposeId" :options="purposes" label-key="purpose_name" placeholder="Select Purpose" /></div>
				<span class="text-gray-500">End-use</span>
				<div class="col-span-3"><searchselect v-model="selectedEnduseId" :options="enduses" label-key="enduse_name" placeholder="Select End-use" /></div>
			</div>

			<div class="flex justify-between items-center mt-3 text-sm">
				<span class="text-gray-500">{{ filledRows.length }} item(s)</span>
				<div class="flex gap-3 text-blue-600">
					<button type="button" @click="setExpanded(true)">Expand all</button>
					<button type="button" @click="setExpanded(false)">Collapse all</button>
				</div>
			</div>

			<div class="border border-gray-200 rounded-xl max-h-[65vh] overflow-y-auto text-sm mt-1" @scroll="onTableScroll">
				<table class="w-full text-sm">
					<thead class="bg-blue-50 sticky top-0 z-10">
						<tr class="font-semibold text-center">
							<td class="!border-x !border-b p-1" width="3%">#</td>
							<td class="!border-x !border-b p-1" width="6%">Qty</td>
							<td class="!border-x !border-b p-1" width="8%">UOM</td>
							<td class="!border-x !border-b p-1" width="12%">PN No</td>
							<td class="!border-x !border-b p-1 text-left">Description</td>
							<td class="!border-x !border-b p-1" width="8%">WH Stock</td>
							<td class="!border-x !border-b p-1" width="10%">Date Needed</td>
							<td class="!border-x !border-b p-1" width="3%">
								<button @click="addRow" type="button" title="Add item" class="bg-blue-600 p-1 rounded-full"><PlusIcon class="size-4 text-white" /></button>
							</td>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(row, index) in rows" :key="row.id" class="align-top">
							<td class="!border-x !border-b p-1 text-center">{{ index + 1 }}</td>
							<td class="!border-x !border-b">
								<input v-model="row.qty" type="number" min="0" step="any" placeholder="00" class="outline-none w-full p-1 text-center" :class="{ 'bg-red-50': row.variantId && !qtyOk(row) }" />
							</td>
							<td class="!border-x !border-b">
								<input
									type="text" autocomplete="off"
									:value="uomDrop.row === index ? uomDrop.q : row.uom"
									:placeholder="row.uom || 'UOM'"
									@focus="openUom(index, $event.target)" @input="typeUom" @blur="closeUom"
									@keydown.down.prevent="moveUom(1)" @keydown.up.prevent="moveUom(-1)"
									@keydown.enter.prevent="pickUom(uomResults[uomDrop.active])" @keydown.esc="$event.target.blur()"
									class="outline-none w-full p-1 text-center"
									:class="{ 'bg-red-50': row.variantId && !String(row.uom ?? '').trim() }"
								/>
							</td>
							<td class="!border-x !border-b p-1 text-center break-all">{{ row.pn }}</td>
							<td class="!border-x !border-b p-1">
								<input
									v-if="!row.variantId"
									:data-row="index" type="text" autocomplete="off" :value="row.searchQuery"
									@input="onSearchInput(index, $event)" @focus="openSearch(index, $event.target, 0)" @blur="closeSearch"
									@keydown.down.prevent="moveActive(1)" @keydown.up.prevent="moveActive(-1)"
									@keydown.enter.prevent="selectVariant(index, search.results[search.active])" @keydown.esc="closeSearch"
									class="w-full border rounded px-2 py-1 outline-none focus:border-blue-500"
									placeholder="Search item name, code, part no, size, color..."
								/>

								<div v-else class="px-1">
									<div class="flex items-start justify-between gap-2">
										<button type="button" class="font-semibold text-left" :aria-expanded="row.expanded" @click="row.expanded = !row.expanded">
											{{ row.expanded ? '▾' : '▸' }} {{ row.itemName }}
										</button>
										<button type="button" @click="changeItem(index)" class="text-xs text-blue-600 shrink-0">Change item</button>
									</div>

									<p class="text-xs leading-relaxed text-gray-700 break-words">
										<span v-for="([label, value], n) in specLines(row)" :key="label">
											<span class="text-gray-400">{{ label }}:</span> {{ value }}{{ n < specLines(row).length - 1 ? '; ' : '' }}
										</span>
									</p>
									<p v-if="!row.expanded && row.otherDescription" class="text-xs italic text-gray-600 break-words">{{ row.otherDescription }}</p>
									<div v-if="!row.expanded && row.showPhoto" class="flex gap-1 mt-1">
										<template v-for="(photo, p) in row.images" :key="p">
											<img v-if="photo.url" :src="photo.url" @click="viewPhoto(row, photo)" class="w-10 h-10 object-cover border rounded cursor-zoom-in" />
										</template>
									</div>

									<div v-if="row.expanded" class="space-y-2 pt-1 pb-2">
										<textarea v-model="row.otherDescription" rows="2" placeholder="Additional description" class="w-full border rounded px-2 py-1 outline-none focus:border-blue-500"></textarea>
										<label class="inline-flex items-center gap-2 text-xs text-gray-600">
											<input type="checkbox" v-model="row.showPhoto" /> Display photos
										</label>
										<div v-if="row.showPhoto" class="flex flex-wrap gap-3">
											<div v-for="(photo, p) in row.images" :key="p" class="w-28 border rounded-lg overflow-hidden bg-white">
												<div class="relative h-24 bg-gray-50">
													<button v-if="photo.url" type="button" class="block w-full h-full cursor-zoom-in" title="View photo" @click="viewPhoto(row, photo)">
														<img :src="photo.url" class="w-full h-full object-cover" />
													</button>
													<label v-else class="flex flex-col items-center justify-center h-full text-xs text-gray-400 cursor-pointer hover:text-blue-600 hover:bg-blue-50">
														<PhotoIcon class="size-6" /> Add photo
														<input type="file" accept="image/*" class="sr-only" @change="pickPhoto(photo, $event)" />
													</label>
													<span v-if="photoState(photo)" class="absolute top-1 left-1 rounded px-1.5 text-[10px] text-white" :class="badge(photo)">{{ photoState(photo) }}</span>
												</div>
												<div v-if="photo.url || photoState(photo)" class="flex justify-around border-t py-1">
													<button v-if="photo.url" type="button" title="View" aria-label="View photo" @click="viewPhoto(row, photo)"><EyeIcon class="size-4 text-gray-600" /></button>
													<label v-if="photo.url" title="Replace" class="cursor-pointer">
														<ArrowPathIcon class="size-4 text-blue-600" />
														<input type="file" accept="image/*" class="sr-only" aria-label="Replace photo" @change="pickPhoto(photo, $event)" />
													</label>
													<button v-if="photo.url" type="button" title="Remove" aria-label="Remove photo" @click="removePhoto(photo)"><TrashIcon class="size-4 text-red-600" /></button>
													<button v-if="photoState(photo)" type="button" title="Undo" aria-label="Undo change" @click="undoPhoto(photo)"><ArrowUturnLeftIcon class="size-4 text-gray-600" /></button>
												</div>
											</div>
										</div>
										<div v-if="changed(row) && !isAdmin" class="text-xs text-amber-600">Photo changes are saved on this PR only.</div>
									</div>
								</div>
							</td>
							<td class="!border-x !border-b p-1"><input v-model="row.whStock" type="text" class="outline-none w-full" /></td>
							<td class="!border-x !border-b p-1"><input v-model="row.dateNeeded" type="date" class="outline-none w-full" /></td>
							<td class="!border-x !border-b p-1 text-center">
								<button @click="removeRow(index)" type="button" title="Remove item" class="bg-red-600 p-1 rounded-full"><XMarkIcon class="size-4 text-white" /></button>
							</td>
						</tr>
						<tr>
							<td colspan="8" class="!border-x !border-b px-2 py-1">
								<button type="button" @click="addRow" class="inline-flex items-center gap-1 text-blue-600"><PlusIcon class="size-4" /> Add Item</button>
							</td>
						</tr>
						<tr>
							<td class="p-0" colspan="8">
								<label class="block px-2 pt-2 font-semibold">Notes</label>
								<textarea v-model="notes" class="w-full p-2 outline-none" rows="2" placeholder="Add Notes Here .."></textarea>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div v-if="signatories.length" class="flex flex-wrap justify-center items-start gap-y-6 pt-6">
				<div v-for="(sig, sigIndex) in signatories" :key="sigIndex" class="px-2 text-center" :style="{ width: `${100 / signatoriesPerRow}%` }">
					<div class="max-w-xs mx-auto text-left text-sm font-medium text-gray-700 mb-2">{{ sig.signatory_name }}:</div>
					<div class="max-w-xs mx-auto text-sm">
						<div v-if="sigIndex === 0">
							<div class="border-b border-gray-500 py-1">{{ currentUser?.employee_name || 'Loading...' }}</div>
							<div class="text-xs text-gray-500">{{ currentUser?.position || 'Position' }}</div>
						</div>
						<!-- one dropdown: selected names show in the field, tick to add or remove -->
						<div v-else class="relative" @focusout="onSigFocusOut" @keydown.esc="openSig = null">
							<button
								type="button" @mousedown.prevent @click="toggleSig(sigIndex)" :aria-expanded="openSig === sigIndex"
								class="w-full flex items-center gap-1 border-b border-gray-500 py-1 px-1"
							>
								<span class="flex-1 text-center break-words" :class="{ 'text-gray-400': !selected(sig).length }">
									{{ selected(sig).map(e => e.employee_name).join('/') || 'Select Employee' }}
								</span>
								<span class="text-gray-500">▾</span>
							</button>
							<div class="text-xs text-gray-500 break-words">{{ selected(sig).map(e => e.position).filter(Boolean).join('/') }}</div>

							<div v-if="openSig === sigIndex" class="absolute left-0 right-0 top-full z-50 bg-white border rounded shadow-lg text-left">
								<input v-model="sigSearch" v-focus type="text" placeholder="Search employee..." class="w-full border-b px-2 py-1 outline-none" />
								<ul class="max-h-40 overflow-y-auto">
									<li v-for="emp in searchEmployees(sig)" :key="emp.id" @mousedown.prevent="toggleEmployee(sig, emp.id)" class="flex items-center gap-2 px-2 py-1 cursor-pointer hover:bg-gray-100">
										<input type="checkbox" :checked="sig.employee_ids.includes(emp.id)" tabindex="-1" class="pointer-events-none" />
										{{ emp.employee_name }}
									</li>
									<li v-if="!searchEmployees(sig).length" class="px-2 py-1 text-gray-400 italic">No results found</li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<div class="mt-2 flex justify-end gap-2">
				<button
					v-if="editId && ['Draft', 'Saved'].includes(prStatus)"
					type="button" @click="askCancel = true" :disabled="!!saving"
					class="mr-auto rounded-lg px-4 py-2 text-sm font-medium bg-red-600 text-white hover:bg-red-700 disabled:opacity-50"
				>Cancel PR</button>
				<button
					v-if="!['Saved', 'Cancelled'].includes(prStatus)"
					type="button" @click="saveDraft" :disabled="!canDraft || !!saving"
					class="rounded-lg px-4 py-2 text-sm font-medium bg-yellow-400 text-gray-900 hover:bg-yellow-500 w-36 disabled:opacity-50 disabled:cursor-not-allowed"
				>{{ saving === 'Draft' ? 'Saving...' : 'Save as Draft' }}</button>
				<button
					v-if="!isCancelled"
					type="button" @click="proceed" :disabled="!canProceed || !!saving"
					class="rounded-lg px-4 py-2 text-sm font-medium bg-blue-600 text-white hover:bg-blue-700 w-36 disabled:opacity-50 disabled:cursor-not-allowed"
				>{{ saving === 'Saved' ? 'Saving...' : (prStatus === 'Saved' ? 'Save changes' : 'Proceed') }}</button>
			</div>
		</pageCard>

		<Teleport to="body">
			<ul
				v-if="uomDrop.row !== null"
				@mousedown.prevent
				class="fixed z-[70] overflow-y-auto bg-white border border-gray-300 rounded shadow-lg text-sm"
				:style="{
					top: uomDrop.top === null ? 'auto' : uomDrop.top + 'px',
					bottom: uomDrop.bottom === null ? 'auto' : uomDrop.bottom + 'px',
					left: uomDrop.left + 'px', width: uomDrop.width + 'px', maxHeight: uomDrop.maxHeight + 'px',
				}"
			>
				<li
					v-for="(u, i) in uomResults" :key="u.id"
					:data-uom-active="i === uomDrop.active"
					@click="pickUom(u)" @mouseenter="uomDrop.active = i"
					class="px-3 py-1.5 cursor-pointer"
					:class="{ 'bg-blue-50': i === uomDrop.active }"
				>{{ u.uom_name }}</li>
				<li v-if="!uomResults.length" class="px-3 py-2 text-gray-400 italic">No results found</li>
			</ul>

			<div
				v-if="search.row !== null && search.status !== 'idle'"
				class="fixed z-[70] overflow-y-auto bg-white border border-gray-300 rounded shadow-lg text-sm"
				:style="{ top: search.top + 'px', left: search.left + 'px', width: search.width + 'px', maxHeight: search.maxHeight + 'px' }"
			>
				<ul v-if="search.results.length">
					<li
						v-for="(v, i) in search.results" :key="v.variant_id"
						@mousedown.prevent="selectVariant(search.row, v)" @mouseenter="search.active = i"
						class="px-3 py-1.5 border-b cursor-pointer"
						:class="{ 'opacity-50 !cursor-not-allowed': isUsed(v.variant_id, search.row), 'bg-blue-50': i === search.active }"
					>
						<div class="flex justify-between gap-2">
							<strong>{{ v.variant_item_code || v.item_code }}</strong>
							<span v-if="isUsed(v.variant_id, search.row)" class="text-xs text-gray-400">Already added</span>
						</div>
						<div class="text-gray-700">{{ v.item_description }}</div>
						<div class="text-xs text-gray-500">{{ resultDetails(v) }}</div>
					</li>
				</ul>
				<div v-else class="px-3 py-2 text-gray-400 italic">{{ search.status === 'loading' ? 'Searching...' : 'No results found' }}</div>
			</div>

			<div v-if="askCancel" class="fixed inset-0 z-[75] bg-black/50 flex items-center justify-center p-4" @click.self="askCancel = false">
				<div role="dialog" aria-modal="true" class="bg-white rounded-xl shadow-2xl w-full max-w-md p-5 text-sm space-y-3">
					<h3 class="font-bold text-base">Cancel this PR?</h3>
					<textarea v-model="cancelReason" rows="3" maxlength="255" placeholder="Reason (required)" class="w-full border rounded p-2 outline-none focus:border-blue-500"></textarea>
					<div class="flex justify-end gap-2">
						<button type="button" @click="askCancel = false" class="px-4 py-2 border rounded-lg">Back</button>
						<button type="button" @click="cancelPR" :disabled="!cancelReason.trim() || cancelling" class="px-4 py-2 rounded-lg bg-red-600 text-white disabled:opacity-50">{{ cancelling ? 'Cancelling...' : 'Cancel PR' }}</button>
					</div>
				</div>
			</div>

			<div v-if="askUpdate" class="fixed inset-0 z-[75] bg-black/50 flex items-center justify-center p-4" @click.self="askUpdate = false">
				<div role="dialog" aria-modal="true" class="bg-white rounded-2xl shadow-2xl w-full max-w-lg text-sm overflow-hidden">
					<div class="flex gap-3 p-5 border-b">
						<div class="size-10 shrink-0 rounded-full bg-blue-100 flex items-center justify-center"><PhotoIcon class="size-5 text-blue-700" /></div>
						<div>
							<h3 class="text-base font-bold">Update item photos too?</h3>
							<p class="text-gray-500">You changed photos on {{ changedRows.length }} item(s).</p>
						</div>
					</div>
					<div class="max-h-[45vh] overflow-y-auto px-5 divide-y">
						<div v-for="row in changedRows" :key="row.id" class="py-3">
							<p class="font-semibold mb-2">{{ row.itemName }}</p>
							<div class="flex flex-wrap gap-4">
								<template v-for="(photo, p) in row.images" :key="p">
									<div v-if="photoState(photo)" class="text-center">
										<div class="flex items-center gap-1">
											<img v-if="photo.original" :src="photo.original" class="size-14 object-cover rounded border opacity-50" />
											<ChevronRightIcon v-if="photo.original" class="size-4 text-gray-400" />
											<img v-if="photo.url" :src="photo.url" class="size-14 object-cover rounded border" />
											<div v-else class="size-14 rounded border border-dashed flex items-center justify-center"><TrashIcon class="size-5 text-red-500" /></div>
										</div>
										<span class="inline-block mt-1 rounded px-1.5 text-[10px] text-white" :class="badge(photo)">{{ photoState(photo) }}</span>
									</div>
								</template>
							</div>
						</div>
					</div>
					<div class="bg-gray-50 border-t p-4">
						<p class="text-xs text-gray-500 mb-3">“PR and item” also changes these photos in the item masterfile. “PR only” leaves the masterfile as it is.</p>
						<div class="flex flex-wrap justify-end gap-2">
							<button type="button" @click="askUpdate = false" class="mr-auto px-3 py-2 text-gray-600">Cancel</button>
							<button type="button" @click="saveAndProceed(false)" class="px-4 py-2 rounded-lg border bg-white hover:bg-gray-100">PR only</button>
							<button type="button" @click="saveAndProceed(true)" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">PR and item</button>
						</div>
					</div>
				</div>
			</div>

			<div v-if="viewer.photos.length" class="fixed inset-0 z-[80] bg-black/85 flex flex-col items-center justify-center gap-3 p-4 text-white" @click.self="viewer.photos = []">
				<button type="button" aria-label="Close" class="absolute top-4 right-4" @click="viewer.photos = []"><XMarkIcon class="size-7" /></button>
				<img :src="viewer.photos[viewer.index]" class="max-w-full max-h-[75vh] rounded" />
				<div class="flex items-center gap-4 text-sm">
					<button v-if="viewer.photos.length > 1" type="button" aria-label="Previous photo" @click="stepPhoto(-1)"><ChevronLeftIcon class="size-7" /></button>
					<span>{{ viewer.title }} ({{ viewer.index + 1 }} of {{ viewer.photos.length }})</span>
					<button v-if="viewer.photos.length > 1" type="button" aria-label="Next photo" @click="stepPhoto(1)"><ChevronRightIcon class="size-7" /></button>
				</div>
			</div>
		</Teleport>
	</navigation>
</template>

<style scoped>
.pr-head :deep(*) {
	box-shadow: none !important;
}
</style>