<script setup>
import { ref, computed, onMounted } from "vue";
import { useRoute } from "vue-router";
import axios from "axios";
import navigation from "@/components/layouts/navigation.vue";

const prId = useRoute().params.id;
const pr = ref({ pr_items: [], pr_signatories: [] });

onMounted(async () => {
	try {
		const res = await axios.get(`/api/pr/${prId}`);
		if (!res.data.success) return;
		pr.value = res.data.data;
	} catch (err) {
		console.error('Failed to fetch PR:', err);
	}
});

// Header: all default locations of the company.
// If none is marked as default, show the PR's own location.
const headerLocations = computed(() => {
	const all = pr.value.company?.companylocation ?? [];
	const defaults = all.filter(l => Number(l.is_default) === 1);
	return defaults.length ? defaults : all.filter(l => l.id == pr.value.company_location_id);
});

// Variant details + additional description (no "Other:" label)
const details = (item) => [
	...[
		['Type', item.type],
		['Model', item.model],
		['Size', item.size],
		['Color', item.color],
		['Material', item.material],
		['Rating', item.rating],
		['Other Specs', item.other_specs],
	].filter(([, v]) => v && String(v).trim())
	 .map(([l, v]) => `${l}: ${v}`),
	String(item.other_description ?? '').trim(),
].filter(Boolean).join('; ');

const photos = (item) =>
	item.show_photo === 0 || item.show_photo === false
		? []
		: (item.photo_urls ?? []).filter(Boolean);

// Authorization header
const authHeaders = () => ({
	Authorization: `Bearer ${localStorage.getItem('token')}`
});

// Excel export
const exporting = ref(false);

const exportPR = async () => {
	if (exporting.value) return;

	exporting.value = true;

	try {
		const res = await axios.get(`/api/pr/${prId}/export`, {
			responseType: 'blob',
			headers: authHeaders(),
			timeout: 120000,
		});

		// Check that response is a valid XLSX file.
		// XLSX files are ZIP files and start with PK.
		const start = new Uint8Array(
			await res.data.slice(0, 2).arrayBuffer()
		);

		if (start[0] !== 0x50 || start[1] !== 0x4b) {
			const errorText = await res.data.text();

			alert(
				'The server did not return an Excel file:\n' +
				errorText.slice(0, 300)
			);

			return;
		}

		const blob = new Blob([res.data], {
			type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
		});

		const url = URL.createObjectURL(blob);
		const link = document.createElement('a');

		const fileName = String(pr.value.pr_no ?? prId)
			.replace(/[^A-Za-z0-9-]/g, '_');

		link.href = url;
		link.download = `${fileName}.xlsx`;

		document.body.appendChild(link);
		link.click();

		// Delay cleanup to allow the browser to start downloading.
		setTimeout(() => {
			link.remove();
			URL.revokeObjectURL(url);
		}, 1000);

	} catch (err) {
		console.error('Failed to export PR:', err);

		if (err.response?.data instanceof Blob) {
			const errorText = await err.response.data.text();
			alert('Export failed:\n' + errorText.slice(0, 300));
		} else if (err.code === 'ECONNABORTED') {
			alert('Export timed out. Please try again.');
		} else if (err.response?.status === 401) {
			alert('Session expired. Please log in again.');
		} else {
			alert('Failed to export the PR. Please try again.');
		}
	} finally {
		exporting.value = false;
	}
};

// Print PR form only
const printPR = () => {
	const el = document.getElementById('pr-print');
	if (!el) return;

	const frame = document.createElement('iframe');
	frame.style.cssText =
		'position:fixed;right:0;bottom:0;width:0;height:0;border:0';

	document.body.appendChild(frame);

	const styles = [
		...document.querySelectorAll('link[rel="stylesheet"], style')
	].map(n => n.outerHTML).join('');

	const doc = frame.contentDocument;

	doc.open();
	doc.write(`<!DOCTYPE html>
		<html>
		<head>
			<title>${pr.value.pr_no ?? 'PR'}</title>
			${styles}
			<style>
				@page { size: A4; margin: 8mm }

				html, body {
					margin: 0 !important;
					padding: 0 !important;
					height: auto !important;
					min-height: 0 !important;
					background: #fff !important;
				}

				body > * {
					margin-top: 0 !important;
				}

				#pr-print {
					width: 190mm !important;
					max-width: 190mm !important;
					margin: 0 auto !important;
					padding: 0 !important;
					box-shadow: none !important;
					border-radius: 0 !important;
				}

				.no-print {
					display: none !important;
				}
			</style>
		</head>
		<body>${el.outerHTML}</body>
		</html>`);

	doc.close();

	// wait for the logo and item photos before printing
	const printFrame = async () => {
		await Promise.all([...doc.images].map(img => img.decode().catch(() => {})));
		frame.contentWindow.focus();
		frame.contentWindow.print();
		setTimeout(() => frame.remove(), 1000);
	};
	setTimeout(printFrame, 600);
};

// One block per signatory label: names and positions joined with "/"
const signatories = computed(() => {
	const groups = new Map();
	for (const s of pr.value.pr_signatories ?? []) {
		const key = `${s.order_no}|${s.signatory_name}`;
		if (!groups.has(key)) {
			groups.set(key, { key, order_no: s.order_no, signatory_name: s.signatory_name, names: [], positions: [] });
		}
		const g = groups.get(key);
		if (s.employee_name) g.names.push(s.employee_name);
		if (s.employee_position) g.positions.push(s.employee_position);
	}
	return [...groups.values()]
		.sort((a, b) => a.order_no - b.order_no)
		.map(g => ({ ...g, employee_name: g.names.join('/'), employee_position: g.positions.join('/') }));
});

const perRow = computed(() => {
	const n = signatories.value.length;
	return n <= 3 ? n : Math.ceil(n / 2);
});
</script>

<template>
	<navigation>
		<section class="py-8">
			<div id="pr-print" class="relative w-full max-w-6xl mx-auto bg-white shadow-lg p-8">
				<!-- watermark: inside #pr-print so it is printed too -->
				<div v-if="['Draft', 'Cancelled'].includes(pr.status)" class="pr-watermark" :class="pr.status === 'Draft' ? 'pr-watermark-draft' : 'pr-watermark-cancelled'">
					{{ pr.status }}
				</div>

				<div class="pr-sheet text-sm">
					<!-- Header -->
					<div class="pr-header">
						<div class="flex items-center justify-center p-2">
							<img
								v-if="pr.company?.logo_url"
								:src="pr.company.logo_url"
								:alt="pr.company.company_name"
								class="h-24 w-full object-contain object-right"
							>
						</div>

						<div class="flex flex-col justify-center text-center p-2 border-r-2 border-black">
							<div class="pr-company text-lg font-extrabold uppercase leading-tight">
								{{ pr.company?.company_name }}
							</div>
							<div v-for="loc in headerLocations" :key="loc.id" class="pr-address text-xs leading-snug">
								<span class="font-bold">({{ loc.location }})</span>
								{{ [loc.address, loc.telephone].filter(Boolean).join(' - ') }}
							</div>
						</div>

						<div class="flex flex-col items-center justify-center p-2 text-center">
							<div class="pr-title text-lg font-extrabold uppercase whitespace-nowrap">
								Purchase Request
							</div>
							<div v-if="pr.status === 'Draft'" class="text-xs font-bold text-yellow-700">DRAFT</div>
							<div v-else-if="pr.status === 'Cancelled'" class="text-xs font-bold text-red-600">CANCELLED</div>
						</div>
					</div>

					<!-- Head details -->
					<table class="table-fixed">
						<colgroup>
							<col style="width:9rem"><col><col style="width:9rem"><col>
						</colgroup>
						<tbody>
							<tr>
								<td class="pr-label">Location</td>
								<td class="px-2 py-0.5 break-words">{{ pr.company_location_name }}</td>
								<td class="pr-label">Department</td>
								<td class="px-2 py-0.5 break-words">
									{{ pr.department_name }}<template v-if="pr.department_code"> ({{ pr.department_code }})</template>
								</td>
							</tr>
							<tr>
								<td class="pr-label">Date Prepared</td>
								<td class="px-2 py-0.5">{{ pr.date_prepared }}</td>
								<td class="pr-label">Requestor</td>
								<td class="px-2 py-0.5 break-words">{{ pr.requestor_name }}</td>
							</tr>
							<tr>
								<td class="pr-label">Purchase Number</td>
								<td class="px-2 py-0.5 font-bold">{{ pr.pr_no }}</td>
								<td class="pr-label">Urgency</td>
								<td class="px-2 py-0.5">{{ pr.qualifier_name }}</td>
							</tr>
							<tr>
								<td class="pr-label">Purpose</td>
								<td class="px-2 py-0.5 break-words" colspan="3">{{ pr.purpose_name }}</td>
							</tr>
							<tr>
								<td class="pr-label">End-use</td>
								<td class="px-2 py-0.5 break-words" colspan="3">{{ pr.enduse_name }}</td>
							</tr>
						</tbody>
					</table>

					<!-- Items -->
					<table class="table-fixed">
						<colgroup>
							<col style="width:2.5rem"><col style="width:3.5rem"><col style="width:4rem">
							<col style="width:8rem"><col><col style="width:5rem"><col style="width:7rem">
						</colgroup>
						<thead class="bg-blue-100">
							<tr class="font-bold text-center">
								<td class="px-1 py-1">#</td>
								<td class="px-1">Qty</td>
								<td class="px-1">UOM</td>
								<td class="px-1">PN No</td>
								<td class="px-1">Description</td>
								<td class="px-1">WH Stock</td>
								<td class="px-1">Date Needed</td>
							</tr>
						</thead>
						<tbody>
							<tr v-for="(item, index) in pr.pr_items" :key="item.id" class="align-top">
								<td class="px-1 py-1 text-center">{{ index + 1 }}</td>
								<td class="px-1 py-1 text-center">{{ item.qty }}</td>
								<td class="px-1 py-1 text-center">{{ item.uom }}</td>
								<td class="px-1 py-1 text-center break-all">{{ item.part_no }}</td>
								<td class="px-2 py-1">
									<p class="break-words">
										<strong class="font-extrabold">{{ item.item_description }}</strong><template v-if="details(item)">; {{ details(item) }}</template>
									</p>
									<div v-if="photos(item).length" class="flex flex-wrap gap-1 my-1">
										<img v-for="(src, p) in photos(item)" :key="p" :src="src" class="size-16 object-cover border border-black" />
									</div>
								</td>
								<td class="px-1 py-1 text-center">{{ item.wh_stocks }}</td>
								<td class="px-1 py-1 text-center">{{ item.date_needed?.slice(0, 10) }}</td>
							</tr>
						</tbody>
					</table>

					<!-- Notes -->
					<table>
						<tbody>
							<tr>
								<td class="px-2 py-1">
									<div class="font-bold">Notes:</div>
									<div class="whitespace-pre-line break-words">{{ pr.notes }}</div>
								</td>
							</tr>
							<tr>
								<td class="px-2 py-0.5 bg-gray-100 font-bold text-center">--- Nothing Follows ---</td>
							</tr>
						</tbody>
					</table>

					<!-- Signatories -->
					<div v-if="signatories.length" class="flex flex-wrap justify-center gap-y-6 pt-4 pb-4">
						<div
							v-for="sig in signatories"
							:key="sig.key"
							class="px-3 text-center"
							:style="{ width: `${100 / perRow}%` }"
						>
							<div class="max-w-xs mx-auto text-left font-bold mb-2">{{ sig.signatory_name }}:</div>
							<div class="max-w-xs mx-auto">
								<div class="min-h-9 flex items-end justify-center border-b border-black font-semibold px-2 py-1 break-words">
									{{ sig.employee_name }}
								</div>
								<div class="px-2 text-xs break-words">{{ sig.employee_position }}</div>
							</div>
						</div>
					</div>
				</div>

				<div class="mt-4 flex justify-between flex-wrap gap-2 no-print">
					<a href="/pr_list" class="inline-flex items-center rounded-lg px-4 py-3 text-sm font-medium border border-blue-300 text-blue-900 hover:bg-blue-100">
						Back
					</a>
					<div class="flex gap-2">
						<button type="button" @click="printPR" class="inline-flex items-center rounded-lg px-4 py-3 text-sm font-medium shadow-sm bg-blue-600 text-white hover:bg-blue-700">
							Print
						</button>
						<button type="button" @click="exportPR" :disabled="exporting" class="inline-flex items-center rounded-lg px-4 py-3 text-sm font-medium shadow-sm bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">
							{{ exporting ? 'Exporting...' : 'Export' }}
						</button>
					</div>
				</div>
			</div>
		</section>
	</navigation>
</template>

<style>
.pr-sheet {
	border: 2px solid #000;
	color: #000;
}
.pr-sheet > * + * {
	border-top: 2px solid #000;
}
.pr-header {
	display: grid;
	grid-template-columns: 13rem 1fr 13rem;
}
.pr-sheet table {
	width: 100%;
	border-collapse: collapse;
}
.pr-sheet td {
	border: 1px solid #000 !important;
}
/* the thick outer and section lines replace the cell edges */
.pr-sheet td:first-child { border-left: 0 !important; }
.pr-sheet td:last-child { border-right: 0 !important; }
.pr-sheet table > :first-of-type:not(colgroup) > tr:first-child > td,
.pr-sheet table > colgroup + * > tr:first-child > td { border-top: 0 !important; }
.pr-sheet table > :last-child > tr:last-child > td { border-bottom: 0 !important; }
.pr-label {
	padding: 2px 8px;
	font-weight: 700;
	background: #f3f4f6;
	white-space: nowrap;
}
#pr-print {
	-webkit-print-color-adjust: exact;
	print-color-adjust: exact;
}

.pr-watermark {
	position: absolute;
	top: 50%;
	left: 50%;
	transform: translate(-50%, -50%) rotate(-35deg);
	font-size: 7rem;
	font-weight: 800;
	text-transform: uppercase;
	white-space: nowrap;
	opacity: 0.25;
	pointer-events: none;
	z-index: 10;
}
.pr-watermark-draft { color: #eab308; }
.pr-watermark-cancelled { color: #dc2626; }

@media print {
	.pr-watermark { position: fixed; } /* repeats on every page */
	.no-print { display: none !important; }
	body * { visibility: hidden; }
	#pr-print, #pr-print * { visibility: visible; }
	#pr-print {
		position: absolute;
		left: 0;
		top: 0;
		width: 190mm;
		max-width: 190mm;
		margin: 0;
		padding: 0;
		box-shadow: none;
	}

		#pr-print .pr-header {
			grid-template-columns: 7rem minmax(0, 1fr) 7rem;
		}
		#pr-print .pr-header img {
			height: 4.5rem;
		}
		#pr-print .pr-company {
			font-size: 15px;
		}
		#pr-print .pr-address {
			font-size: 9px;
			white-space: nowrap;
		}
		#pr-print .pr-title {
			font-size: 13px;
			white-space: normal;
			line-height: 1.2;
		}
}
</style>