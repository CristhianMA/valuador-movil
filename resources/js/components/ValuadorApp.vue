<script setup>
import { computed, onMounted, reactive, ref } from 'vue';

const form = reactive({
  brand: 'Samsung',
  model: 'Galaxy A16 5G',
  storage: '128 GB',
  damage_description: '',
  lock_status: 'libre',
  asking_price: '',
});

const evaluations = ref([]);
const kpis = ref({
  total_evaluated: 0,
  viable_count: 0,
  avg_margin_pct: 0,
  potential_profit_sum: 0,
  sold_count: 0,
  real_invested_sum: 0,
  real_part_cost_sum: 0,
  real_revenue_sum: 0,
  real_net_profit_sum: 0,
  real_margin_pct: 0,
});
const currentResult = ref(null);
const loading = ref(false);
const deletingId = ref(null);
const updatingStatusId = ref(null);
const savingReceptionId = ref(null);
const receptionSavedId = ref(null);
const copiedId = ref(null);
const exportingCsv = ref(false);
const errorMsg = ref('');

const paidPriceDraft = ref('');
const actualPartCostDraft = ref('');
const soldPriceDraft = ref('');

const receptionDraft = reactive({
  imei_clean: false,
  no_account_lock: false,
  powers_and_charges: false,
  touch_cameras_ok: false,
  frame_screws_ok: false,
  notes: '',
});

const receptionItems = [
  { key: 'imei_clean', label: 'IMEI limpio (*#06#)' },
  { key: 'no_account_lock', label: 'Sin cuenta Google / iCloud' },
  { key: 'powers_and_charges', label: 'Enciende / carga / vibra' },
  { key: 'touch_cameras_ok', label: 'Táctil, cámaras y audio OK' },
  { key: 'frame_screws_ok', label: 'Marco, bandeja SIM y tornillos' },
];

const deviceReferences = ref([]);
const savingReference = ref(false);
const deletingReferenceId = ref(null);
const referenceSavedMsg = ref('');

const refForm = reactive({
  brand: '',
  model: '',
  storage: '',
  display_cost: '',
  battery_cost: '',
  back_cover_cost: '',
  resale_price: '',
  parts_value: '',
  notes: '',
});

const searchQuery = ref('');
const verdictFilter = ref('TODOS');
const lockFilter = ref('TODOS');
const purchaseFilter = ref('TODOS');
const formRef = ref(null);

const formatMxn = (val) =>
  new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 0,
  }).format(Number(val || 0));

const syncFinancialDrafts = (item) => {
  if (!item) {
    paidPriceDraft.value = '';
    actualPartCostDraft.value = '';
    soldPriceDraft.value = '';
    return;
  }

  if (item.paid_price !== null && item.paid_price !== undefined && item.paid_price !== '') {
    paidPriceDraft.value = String(Number(item.paid_price));
  } else {
    paidPriceDraft.value = String(Number(item.max_recommended_offer || 0));
  }

  if (item.actual_part_cost !== null && item.actual_part_cost !== undefined && item.actual_part_cost !== '') {
    actualPartCostDraft.value = String(Number(item.actual_part_cost));
  } else {
    actualPartCostDraft.value = String(Number(item.estimated_part_cost || 0));
  }

  if (item.sold_price !== null && item.sold_price !== undefined && item.sold_price !== '') {
    soldPriceDraft.value = String(Number(item.sold_price));
  } else {
    soldPriceDraft.value = String(Number(item.estimated_resale_price || 0));
  }
};

const syncReceptionDraft = (item) => {
  const saved = item?.reception_checklist || {};
  receptionDraft.imei_clean = Boolean(saved.imei_clean);
  receptionDraft.no_account_lock = Boolean(saved.no_account_lock);
  receptionDraft.powers_and_charges = Boolean(saved.powers_and_charges);
  receptionDraft.touch_cameras_ok = Boolean(saved.touch_cameras_ok);
  receptionDraft.frame_screws_ok = Boolean(saved.frame_screws_ok);
  receptionDraft.notes = item?.reception_notes || '';
};

const receptionCheckedCount = (item) => {
  const saved = item?.reception_checklist || {};
  return receptionItems.filter((opt) => Boolean(saved[opt.key])).length;
};

const resetRefForm = () => {
  refForm.brand = '';
  refForm.model = '';
  refForm.storage = '';
  refForm.display_cost = '';
  refForm.battery_cost = '';
  refForm.back_cover_cost = '';
  refForm.resale_price = '';
  refForm.parts_value = '';
  refForm.notes = '';
};

const editReference = (refItem) => {
  if (!refItem) return;
  refForm.brand = refItem.brand || '';
  refForm.model = refItem.model || '';
  refForm.storage = refItem.storage || '';
  refForm.display_cost = String(Number(refItem.display_cost || 0));
  refForm.battery_cost = String(Number(refItem.battery_cost || 0));
  refForm.back_cover_cost = String(Number(refItem.back_cover_cost || 0));
  refForm.resale_price = String(Number(refItem.resale_price || 0));
  refForm.parts_value = String(Number(refItem.parts_value || 0));
  refForm.notes = refItem.notes || '';
};

const fetchReferences = async () => {
  const res = await fetch('/api/device-references');
  if (res.ok) {
    const data = await res.json();
    deviceReferences.value = data.references || [];
  }
};

const saveReference = async () => {
  if (savingReference.value) return;
  errorMsg.value = '';
  referenceSavedMsg.value = '';
  savingReference.value = true;

  try {
    const res = await fetch('/api/device-references', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        brand: refForm.brand,
        model: refForm.model,
        storage: refForm.storage || null,
        display_cost: Number(refForm.display_cost || 0),
        battery_cost: Number(refForm.battery_cost || 0),
        back_cover_cost: Number(refForm.back_cover_cost || 0),
        resale_price: Number(refForm.resale_price || 0),
        parts_value: Number(refForm.parts_value || 0),
        notes: refForm.notes || null,
      }),
    });

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      errorMsg.value = data.message || 'Revisa los campos del catálogo de precios.';
      return;
    }

    await fetchReferences();
    referenceSavedMsg.value = 'Referencia guardada';
    setTimeout(() => {
      referenceSavedMsg.value = '';
    }, 1800);
  } catch {
    errorMsg.value = 'Error de red al guardar en el catálogo.';
  } finally {
    savingReference.value = false;
  }
};

const deleteReference = async (refItem) => {
  if (!refItem?.id || deletingReferenceId.value) return;
  errorMsg.value = '';
  deletingReferenceId.value = refItem.id;

  try {
    const res = await fetch(`/api/device-references/${refItem.id}`, {
      method: 'DELETE',
      headers: { Accept: 'application/json' },
    });
    if (!res.ok) {
      errorMsg.value = 'No se pudo eliminar la referencia.';
      return;
    }
    await fetchReferences();
  } catch {
    errorMsg.value = 'Error de red al eliminar la referencia.';
  } finally {
    deletingReferenceId.value = null;
  }
};

const isQuoteItem = (item) =>
  Boolean(item?.agent_analysis?.quote_mode) ||
  String(item?.verdict || '').toUpperCase() === 'COTIZAR_OFERTA' ||
  Number(item?.asking_price || 0) === 0;

const lockBadge = (lockStatus) => {
  switch (String(lockStatus || 'libre')) {
    case 'operador':
      return {
        label: 'Operador',
        class: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
      };
    case 'cuenta_google_icloud':
      return {
        label: 'Cuenta',
        class: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
      };
    case 'reporte_imei':
      return {
        label: 'Reporte IMEI',
        class: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
      };
    default:
      return {
        label: 'Libre',
        class: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
      };
  }
};

const purchaseBadge = (status) => {
  switch (String(status || 'pendiente')) {
    case 'vendido':
      return {
        label: 'Vendido',
        class: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
      };
    case 'comprado':
      return {
        label: 'Comprado',
        class: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
      };
    case 'cerrado':
      return {
        label: 'Cerrado',
        class: 'bg-slate-700/60 text-slate-300 border-slate-600',
      };
    default:
      return {
        label: 'Pendiente',
        class: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
      };
  }
};

const statusSelectClass = (status) => {
  switch (String(status || 'pendiente')) {
    case 'vendido':
      return 'bg-sky-500/15 border-sky-500/40 text-sky-200';
    case 'comprado':
      return 'bg-emerald-500/15 border-emerald-500/40 text-emerald-200';
    case 'cerrado':
      return 'bg-slate-800 border-slate-600 text-slate-200';
    default:
      return 'bg-amber-500/15 border-amber-500/40 text-amber-200';
  }
};

const verdictBadgeClass = (verdict) => {
  const v = String(verdict || '').toUpperCase();
  if (v.includes('COTIZAR')) {
    return 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30';
  }
  if (v.includes('VIABLE') || v.includes('COMPRAR')) {
    return 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30';
  }
  if (v.includes('NEGOCIAR') || v.includes('PARTES')) {
    return 'bg-amber-500/15 text-amber-300 border-amber-500/30';
  }
  return 'bg-rose-500/15 text-rose-300 border-rose-500/30';
};

const verdictFilterOptions = computed(() => [
  { key: 'TODOS', label: 'Todos', count: evaluations.value.length },
  {
    key: 'VIABLES',
    label: 'Viables',
    count: evaluations.value.filter((e) => e.verdict !== 'DESCARTAR').length,
  },
  {
    key: 'COMPRAR_Y_REPARAR',
    label: 'Reparar',
    count: evaluations.value.filter((e) => e.verdict === 'COMPRAR_Y_REPARAR').length,
  },
  {
    key: 'COMPRAR_PARA_PIEZAS',
    label: 'Piezas',
    count: evaluations.value.filter((e) => e.verdict === 'COMPRAR_PARA_PIEZAS').length,
  },
  {
    key: 'COTIZAR_OFERTA',
    label: 'Cotizar',
    count: evaluations.value.filter((e) => e.verdict === 'COTIZAR_OFERTA').length,
  },
  {
    key: 'DESCARTAR',
    label: 'Descartar',
    count: evaluations.value.filter((e) => e.verdict === 'DESCARTAR').length,
  },
]);

const filteredEvaluations = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();

  return evaluations.value.filter((item) => {
    const matchesVerdict =
      verdictFilter.value === 'TODOS' ||
      (verdictFilter.value === 'VIABLES' && item.verdict !== 'DESCARTAR') ||
      item.verdict === verdictFilter.value;

    if (!matchesVerdict) return false;

    const matchesLock =
      lockFilter.value === 'TODOS' || (item.lock_status || 'libre') === lockFilter.value;

    if (!matchesLock) return false;

    const matchesPurchase =
      purchaseFilter.value === 'TODOS' ||
      (item.purchase_status || 'pendiente') === purchaseFilter.value;

    if (!matchesPurchase) return false;

    if (!q) return true;

    const haystack = [
      item.brand,
      item.model,
      item.storage,
      item.damage_description,
      item.reception_notes,
      item.verdict,
      item.purchase_status,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase();

    return haystack.includes(q);
  });
});

const hasActiveFilters = computed(
  () =>
    searchQuery.value.trim() !== '' ||
    verdictFilter.value !== 'TODOS' ||
    lockFilter.value !== 'TODOS' ||
    purchaseFilter.value !== 'TODOS'
);

const resetFilters = () => {
  searchQuery.value = '';
  verdictFilter.value = 'TODOS';
  lockFilter.value = 'TODOS';
  purchaseFilter.value = 'TODOS';
};

const exportCsv = () => {
  if (exportingCsv.value || !evaluations.value.length) return;
  exportingCsv.value = true;

  const params = new URLSearchParams();
  if (searchQuery.value.trim() !== '') params.set('search', searchQuery.value.trim());
  if (verdictFilter.value !== 'TODOS') params.set('verdict', verdictFilter.value);
  if (lockFilter.value !== 'TODOS') params.set('lock_status', lockFilter.value);
  if (purchaseFilter.value !== 'TODOS') params.set('purchase_status', purchaseFilter.value);

  const queryString = params.toString();
  const url = queryString ? `/api/evaluations/export?${queryString}` : '/api/evaluations/export';
  window.location.assign(url);

  setTimeout(() => {
    exportingCsv.value = false;
  }, 1200);
};

const selectEvaluation = (item) => {
  currentResult.value = item;
  syncFinancialDrafts(item);
  syncReceptionDraft(item);
};

const loadIntoForm = (item) => {
  if (!item) return;
  form.brand = item.brand || '';
  form.model = item.model || '';
  form.storage = item.storage || '';
  form.lock_status = item.lock_status || 'libre';
  form.damage_description = item.damage_description || '';
  form.asking_price = isQuoteItem(item) ? '' : String(item.asking_price ?? '');
  errorMsg.value = '';
  formRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const updatePurchaseStatus = async (
  item,
  newStatus,
  customPaidPrice = null,
  customPartCost = null,
  customSoldPrice = null
) => {
  if (!item?.id || updatingStatusId.value) return;
  errorMsg.value = '';
  updatingStatusId.value = item.id;

  const payload = {
    purchase_status: newStatus,
  };

  if (newStatus === 'comprado') {
    const hasPaid =
      customPaidPrice !== null &&
      customPaidPrice !== undefined &&
      String(customPaidPrice).trim() !== '';
    const rawPaid = hasPaid
      ? customPaidPrice
      : item.paid_price !== null && item.paid_price !== undefined
        ? item.paid_price
        : item.max_recommended_offer;
    payload.paid_price = Number(rawPaid || 0);

    if (customPartCost !== null && customPartCost !== undefined && String(customPartCost).trim() !== '') {
      payload.actual_part_cost = Number(customPartCost || 0);
    } else if (item.actual_part_cost !== null && item.actual_part_cost !== undefined) {
      payload.actual_part_cost = Number(item.actual_part_cost || 0);
    }
  } else if (newStatus === 'vendido') {
    const hasPaid =
      customPaidPrice !== null &&
      customPaidPrice !== undefined &&
      String(customPaidPrice).trim() !== '';
    const rawPaid = hasPaid
      ? customPaidPrice
      : item.paid_price !== null && item.paid_price !== undefined
        ? item.paid_price
        : item.max_recommended_offer;
    payload.paid_price = Number(rawPaid || 0);

    const hasPart =
      customPartCost !== null &&
      customPartCost !== undefined &&
      String(customPartCost).trim() !== '';
    const rawPart = hasPart
      ? customPartCost
      : item.actual_part_cost !== null && item.actual_part_cost !== undefined
        ? item.actual_part_cost
        : item.estimated_part_cost;
    payload.actual_part_cost = Number(rawPart || 0);

    const hasSold =
      customSoldPrice !== null &&
      customSoldPrice !== undefined &&
      String(customSoldPrice).trim() !== '';
    const rawSold = hasSold
      ? customSoldPrice
      : item.sold_price !== null && item.sold_price !== undefined
        ? item.sold_price
        : item.estimated_resale_price;
    payload.sold_price = Number(rawSold || 0);
  } else {
    payload.paid_price = null;
    payload.actual_part_cost = null;
    payload.sold_price = null;
  }

  try {
    const res = await fetch(`/api/evaluations/${item.id}/status`, {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(payload),
    });

    const data = await res.json().catch(() => ({}));

    if (!res.ok) {
      errorMsg.value = data.message || `Error ${res.status} al actualizar el estado.`;
      return;
    }

    if (data.evaluation) {
      const updatedItem = { ...data.evaluation };
      evaluations.value = evaluations.value.map((e) =>
        e.id === updatedItem.id ? updatedItem : e
      );
      if (currentResult.value?.id === updatedItem.id) {
        currentResult.value = updatedItem;
        syncFinancialDrafts(updatedItem);
        syncReceptionDraft(updatedItem);
      }
    }

    if (data.kpis) {
      kpis.value = { ...kpis.value, ...data.kpis };
    }
  } catch {
    errorMsg.value = 'Error de red al actualizar el estado.';
  } finally {
    updatingStatusId.value = null;
  }
};

const saveFinancials = async () => {
  if (!currentResult.value) return;
  const targetStatus =
    currentResult.value.purchase_status === 'vendido' ? 'vendido' : 'comprado';
  await updatePurchaseStatus(
    currentResult.value,
    targetStatus,
    paidPriceDraft.value,
    actualPartCostDraft.value,
    soldPriceDraft.value
  );
};

const saveReception = async () => {
  if (!currentResult.value?.id || savingReceptionId.value) return;
  errorMsg.value = '';
  savingReceptionId.value = currentResult.value.id;

  try {
    const res = await fetch(`/api/evaluations/${currentResult.value.id}/reception`, {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        reception_checklist: {
          imei_clean: receptionDraft.imei_clean,
          no_account_lock: receptionDraft.no_account_lock,
          powers_and_charges: receptionDraft.powers_and_charges,
          touch_cameras_ok: receptionDraft.touch_cameras_ok,
          frame_screws_ok: receptionDraft.frame_screws_ok,
        },
        reception_notes: receptionDraft.notes,
      }),
    });

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      errorMsg.value = data.message || `Error ${res.status} al guardar checklist.`;
      return;
    }

    if (data.evaluation) {
      const updated = { ...data.evaluation };
      evaluations.value = evaluations.value.map((e) =>
        e.id === updated.id ? updated : e
      );
      currentResult.value = updated;
      syncReceptionDraft(updated);
      receptionSavedId.value = updated.id;
      setTimeout(() => {
        if (receptionSavedId.value === updated.id) receptionSavedId.value = null;
      }, 1800);
    }
  } catch {
    errorMsg.value = 'Error de red al guardar checklist de recepción.';
  } finally {
    savingReceptionId.value = null;
  }
};

const buildVendorMessage = (item) => {
  const device = `${item.brand} ${item.model}`.trim();
  const offer = `${formatMxn(item.max_recommended_offer)} MXN`;
  const opening = Number(item.agent_analysis?.opening_offer || 0);
  const status = String(item.lock_status || 'libre');

  if (isQuoteItem(item) && opening > 0 && opening < Number(item.max_recommended_offer)) {
    return `Hola, ¿qué tal? Por el ${device} con ese detalle te puedo ofrecer ${formatMxn(opening)} MXN (tope ${offer} según estado físico). ¿Te late?`;
  }
  if (status === 'cuenta_google_icloud' || status === 'reporte_imei') {
    return `Hola, ¿qué tal? Por el ${device} tal como está (con detalle de ${lockBadge(status).label.toLowerCase()}) te puedo ofrecer hasta ${offer} para piezas. ¿Te animas?`;
  }
  if (status === 'operador') {
    return `Hola, ¿qué tal? Considerando que el ${device} tiene bloqueo de operador y el detalle reportado, te puedo ofrecer hasta ${offer}. ¿Te interesa?`;
  }
  return `Hola, ¿qué tal? Por el ${device} con el detalle que comentas, lo máximo que puedo ofrecerte es ${offer}. ¿Te late?`;
};

const copyMaxOffer = async (item) => {
  if (!item) return;
  const text = buildVendorMessage(item);
  try {
    await navigator.clipboard.writeText(text);
    copiedId.value = item.id;
    setTimeout(() => {
      if (copiedId.value === item.id) copiedId.value = null;
    }, 1800);
  } catch {
    errorMsg.value = 'No se pudo copiar al portapapeles.';
  }
};

const fetchEvaluations = async () => {
  const res = await fetch('/api/evaluations');
  if (res.ok) {
    const data = await res.json();
    evaluations.value = data.evaluations || [];
    if (data.kpis) kpis.value = { ...kpis.value, ...data.kpis };
    if (currentResult.value) {
      const updatedSelected = evaluations.value.find((e) => e.id === currentResult.value.id);
      currentResult.value = updatedSelected || evaluations.value[0] || null;
    } else if (evaluations.value.length > 0) {
      currentResult.value = evaluations.value[0];
    }
    syncFinancialDrafts(currentResult.value);
    syncReceptionDraft(currentResult.value);
  }
};

const submitEvaluation = async () => {
  errorMsg.value = '';
  loading.value = true;
  try {
    const hasAskingPrice = form.asking_price !== '' && form.asking_price !== null;
    const res = await fetch('/api/evaluations', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        ...form,
        asking_price: hasAskingPrice ? Number(form.asking_price) : null,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      errorMsg.value = data.message || 'Revisa los campos del formulario.';
      return;
    }
    currentResult.value = data;
    syncFinancialDrafts(data);
    syncReceptionDraft(data);
    await fetchEvaluations();
  } catch {
    errorMsg.value = 'No se pudo conectar con la API.';
  } finally {
    loading.value = false;
  }
};

const deleteEvaluation = async (item) => {
  if (!item?.id || deletingId.value) return;
  errorMsg.value = '';
  deletingId.value = item.id;
  try {
    const res = await fetch(`/api/evaluations/${item.id}`, {
      method: 'DELETE',
      headers: {
        Accept: 'application/json',
      },
    });
    if (!res.ok) {
      errorMsg.value = 'No se pudo eliminar la evaluación.';
      return;
    }
    if (currentResult.value?.id === item.id) {
      currentResult.value = null;
    }
    await fetchEvaluations();
  } catch {
    errorMsg.value = 'Error de red al eliminar la evaluación.';
  } finally {
    deletingId.value = null;
  }
};

onMounted(() => {
  fetchEvaluations();
  fetchReferences();
});
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100 p-6">
    <div class="max-w-6xl mx-auto space-y-6">
      <header class="space-y-3 border-b border-slate-800 pb-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 class="text-2xl font-bold tracking-tight">Valuador Móvil MX</h1>
            <p class="text-sm text-slate-400">Viabilidad de compra, refacción y reventa en pesos mexicanos</p>
          </div>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-right">
            <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
              <div class="text-xs text-slate-400">Evaluados</div>
              <div class="text-lg font-semibold">{{ kpis.total_evaluated }}</div>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
              <div class="text-xs text-slate-400">Viables</div>
              <div class="text-lg font-semibold text-emerald-400">{{ kpis.viable_count }}</div>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
              <div class="text-xs text-slate-400">Margen prom. est.</div>
              <div class="text-lg font-semibold">{{ kpis.avg_margin_pct }}%</div>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
              <div class="text-xs text-slate-400">Utilidad est.</div>
              <div class="text-lg font-semibold text-sky-400">{{ formatMxn(kpis.potential_profit_sum) }}</div>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-900/60 border border-slate-800/80 rounded-lg px-3.5 py-2 text-xs">
          <span class="font-medium text-slate-300">
            Cierre real ({{ kpis.sold_count }} {{ kpis.sold_count === 1 ? 'vendido' : 'vendidos' }})
          </span>
          <div class="flex flex-wrap items-center gap-4 text-slate-300">
            <span>
              Invertido: <strong class="text-amber-300">{{ formatMxn(kpis.real_invested_sum) }}</strong>
            </span>
            <span>
              Refacción real: <strong class="text-slate-100">{{ formatMxn(kpis.real_part_cost_sum) }}</strong>
            </span>
            <span>
              Ventas: <strong class="text-slate-100">{{ formatMxn(kpis.real_revenue_sum) }}</strong>
            </span>
            <span>
              Utilidad real:
              <strong :class="kpis.real_net_profit_sum >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ formatMxn(kpis.real_net_profit_sum) }} ({{ kpis.real_margin_pct }}%)
              </strong>
            </span>
          </div>
        </div>
      </header>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <form
          ref="formRef"
          @submit.prevent="submitEvaluation"
          class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4"
        >
          <h2 class="text-lg font-semibold">Nueva evaluación</h2>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs text-slate-400 mb-1">Marca</label>
              <input v-model="form.brand" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
            </div>
            <div>
              <label class="block text-xs text-slate-400 mb-1">Modelo</label>
              <input v-model="form.model" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
            </div>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs text-slate-400 mb-1">Almacenamiento</label>
              <input v-model="form.storage" placeholder="128 GB" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
            </div>
            <div>
              <label class="block text-xs text-slate-400 mb-1">Estado / Bloqueo</label>
              <select v-model="form.lock_status" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm">
                <option value="libre">Libre</option>
                <option value="operador">Bloqueo de operador</option>
                <option value="cuenta_google_icloud">Cuenta Google / iCloud</option>
                <option value="reporte_imei">Reporte IMEI</option>
              </select>
            </div>
          </div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="text-xs text-slate-400">Precio pedido (MXN)</label>
              <span class="text-[11px] text-indigo-300">Opcional · Déjalo vacío si piden oferta</span>
            </div>
            <input
              v-model="form.asking_price"
              type="number"
              min="0"
              step="any"
              placeholder="Vacío = calcular cuánto ofrecer"
              class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
            />
          </div>

          <div>
            <label class="block text-xs text-slate-400 mb-1">Daño / Estado físico</label>
            <textarea
              v-model="form.damage_description"
              rows="3"
              required
              placeholder="Ej. Pantalla estrellada pero da imagen y táctil, tapa raspada..."
              class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
            ></textarea>
          </div>

          <p v-if="errorMsg" class="text-sm text-rose-400">{{ errorMsg }}</p>

          <button
            type="submit"
            :disabled="loading"
            class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 py-2.5 font-medium text-sm transition cursor-pointer"
          >
            {{ loading ? 'Evaluando...' : form.asking_price === '' ? 'Calcular oferta sugerida' : 'Calcular viabilidad' }}
          </button>
        </form>

        <div class="lg:col-span-7">
          <div v-if="currentResult" class="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-xs uppercase tracking-wider text-slate-400">
                    {{ currentResult.brand }} {{ currentResult.model }} ·
                    {{ isQuoteItem(currentResult) ? 'Sin precio pedido' : `Pedido ${formatMxn(currentResult.asking_price)}` }}
                  </span>
                  <span
                    class="px-2 py-0.5 rounded-full text-[11px] font-medium border"
                    :class="lockBadge(currentResult.lock_status).class"
                  >
                    {{ lockBadge(currentResult.lock_status).label }}
                  </span>
                  <span
                    class="px-2 py-0.5 rounded-full text-[11px] font-medium border"
                    :class="purchaseBadge(currentResult.purchase_status).class"
                  >
                    {{ purchaseBadge(currentResult.purchase_status).label }}
                    <template v-if="currentResult.purchase_status === 'comprado' && currentResult.paid_price !== null">
                      · {{ formatMxn(currentResult.paid_price) }}
                    </template>
                    <template v-else-if="currentResult.purchase_status === 'vendido' && currentResult.sold_price !== null">
                      · {{ formatMxn(currentResult.sold_price) }}
                    </template>
                  </span>
                </div>
                <h3 class="text-xl font-bold mt-0.5">{{ currentResult.verdict }}</h3>
              </div>
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  @click="loadIntoForm(currentResult)"
                  class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-950 hover:bg-slate-800 border border-slate-700 text-slate-300 transition cursor-pointer"
                  title="Cargar en el formulario para contraoferta"
                >
                  Re-evaluar
                </button>
                <span
                  class="px-3 py-1 rounded-full text-xs font-semibold border"
                  :class="verdictBadgeClass(currentResult.verdict)"
                >
                  Riesgo: {{ currentResult.risk_level }}
                </span>
              </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3 flex items-start justify-between gap-2">
                <div>
                  <div class="text-xs text-slate-400">Oferta máx.</div>
                  <div class="text-base font-bold text-emerald-400">{{ formatMxn(currentResult.max_recommended_offer) }}</div>
                </div>
                <button
                  type="button"
                  @click="copyMaxOffer(currentResult)"
                  class="px-2 py-1 rounded text-[11px] bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-300 transition cursor-pointer"
                  title="Copiar mensaje de oferta"
                >
                  {{ copiedId === currentResult.id ? 'Copiado' : 'Copiar' }}
                </button>
              </div>
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-xs text-slate-400">Refacción est.</div>
                <div class="text-base font-semibold">{{ formatMxn(currentResult.estimated_part_cost) }}</div>
              </div>
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-xs text-slate-400">Reventa est.</div>
                <div class="text-base font-semibold">{{ formatMxn(currentResult.estimated_resale_price) }}</div>
              </div>
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-xs text-slate-400">Utilidad / Margen</div>
                <div class="text-base font-semibold">
                  {{ formatMxn(currentResult.projected_net_profit) }} ({{ currentResult.projected_margin_pct }}%)
                </div>
              </div>
            </div>

            <div class="bg-slate-950/70 border border-slate-800/80 rounded-lg px-3 py-2.5 text-xs space-y-2.5">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-slate-400 mr-1">Seguimiento:</span>
                <button
                  type="button"
                  :disabled="updatingStatusId === currentResult.id"
                  @click="updatePurchaseStatus(currentResult, 'pendiente')"
                  class="px-2.5 py-1 rounded-md border transition cursor-pointer"
                  :class="
                    (currentResult.purchase_status || 'pendiente') === 'pendiente'
                      ? 'bg-amber-500/20 border-amber-400/50 text-amber-200 font-medium'
                      : 'bg-slate-900 border-slate-800 text-slate-400 hover:text-slate-200'
                  "
                >
                  Pendiente
                </button>
                <button
                  type="button"
                  :disabled="updatingStatusId === currentResult.id"
                  @click="updatePurchaseStatus(currentResult, 'comprado', paidPriceDraft, actualPartCostDraft, soldPriceDraft)"
                  class="px-2.5 py-1 rounded-md border transition cursor-pointer"
                  :class="
                    currentResult.purchase_status === 'comprado'
                      ? 'bg-emerald-500/20 border-emerald-400/50 text-emerald-200 font-medium'
                      : 'bg-slate-900 border-slate-800 text-slate-400 hover:text-slate-200'
                  "
                >
                  Comprado
                </button>
                <button
                  type="button"
                  :disabled="updatingStatusId === currentResult.id"
                  @click="updatePurchaseStatus(currentResult, 'vendido', paidPriceDraft, actualPartCostDraft, soldPriceDraft)"
                  class="px-2.5 py-1 rounded-md border transition cursor-pointer"
                  :class="
                    currentResult.purchase_status === 'vendido'
                      ? 'bg-sky-500/20 border-sky-400/50 text-sky-200 font-medium'
                      : 'bg-slate-900 border-slate-800 text-slate-400 hover:text-slate-200'
                  "
                >
                  Vendido
                </button>
                <button
                  type="button"
                  :disabled="updatingStatusId === currentResult.id"
                  @click="updatePurchaseStatus(currentResult, 'cerrado')"
                  class="px-2.5 py-1 rounded-md border transition cursor-pointer"
                  :class="
                    currentResult.purchase_status === 'cerrado'
                      ? 'bg-slate-700 border-slate-500 text-slate-100 font-medium'
                      : 'bg-slate-900 border-slate-800 text-slate-400 hover:text-slate-200'
                  "
                >
                  Cerrado
                </button>
              </div>

              <div
                v-if="currentResult.purchase_status === 'comprado' || currentResult.purchase_status === 'vendido'"
                class="flex flex-wrap items-center gap-2.5 pt-1 border-t border-slate-800/70"
              >
                <label class="flex items-center gap-1.5">
                  <span class="text-slate-400">Pagado MXN:</span>
                  <input
                    v-model="paidPriceDraft"
                    type="number"
                    min="0"
                    step="any"
                    class="w-24 rounded-md bg-slate-900 border border-slate-700 px-2 py-1 text-xs text-emerald-300"
                  />
                </label>

                <label class="flex items-center gap-1.5">
                  <span class="text-slate-400">Refacción real MXN:</span>
                  <input
                    v-model="actualPartCostDraft"
                    type="number"
                    min="0"
                    step="any"
                    class="w-24 rounded-md bg-slate-900 border border-slate-700 px-2 py-1 text-xs text-amber-200"
                  />
                </label>

                <label v-if="currentResult.purchase_status === 'vendido'" class="flex items-center gap-1.5">
                  <span class="text-slate-400">Venta MXN:</span>
                  <input
                    v-model="soldPriceDraft"
                    type="number"
                    min="0"
                    step="any"
                    class="w-24 rounded-md bg-slate-900 border border-slate-700 px-2 py-1 text-xs text-sky-300"
                  />
                </label>

                <button
                  type="button"
                  :disabled="updatingStatusId === currentResult.id"
                  @click="saveFinancials"
                  class="px-2.5 py-1 rounded-md bg-emerald-600/25 hover:bg-emerald-600/40 border border-emerald-500/40 text-emerald-200 transition cursor-pointer"
                >
                  Guardar montos
                </button>
              </div>
            </div>

            <div class="bg-slate-950/70 border border-slate-800/80 rounded-lg px-3 py-2.5 text-xs space-y-2.5">
              <div class="flex items-center justify-between">
                <span class="font-medium text-slate-300">Checklist de recepción e IMEI</span>
                <span class="text-[11px] text-slate-400">
                  {{ receptionItems.filter((opt) => receptionDraft[opt.key]).length }}/{{ receptionItems.length }} verificados
                </span>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                <label
                  v-for="opt in receptionItems"
                  :key="opt.key"
                  class="flex items-center gap-2 rounded-md bg-slate-900/90 border border-slate-800 px-2.5 py-1.5 cursor-pointer hover:border-slate-700"
                >
                  <input
                    v-model="receptionDraft[opt.key]"
                    type="checkbox"
                    class="rounded border-slate-600 bg-slate-950 text-emerald-500 focus:ring-0"
                  />
                  <span class="text-slate-200">{{ opt.label }}</span>
                </label>
              </div>

              <div class="flex flex-col sm:flex-row gap-2 pt-0.5">
                <input
                  v-model="receptionDraft.notes"
                  type="text"
                  placeholder="Notas de entrega (ej. Metro Allende, sin bandeja SIM, incluye caja...)"
                  class="flex-1 rounded-md bg-slate-900 border border-slate-700 px-2.5 py-1.5 text-xs text-slate-200 placeholder:text-slate-500"
                />
                <button
                  type="button"
                  :disabled="savingReceptionId === currentResult.id"
                  @click="saveReception"
                  class="px-3 py-1.5 rounded-md bg-indigo-600/25 hover:bg-indigo-600/40 border border-indigo-500/40 text-indigo-200 font-medium transition cursor-pointer whitespace-nowrap"
                >
                  {{ receptionSavedId === currentResult.id ? 'Guardado' : 'Guardar checklist' }}
                </button>
              </div>
            </div>

            <div class="text-sm space-y-1.5 text-slate-300">
              <p><strong class="text-slate-100">Resumen:</strong> {{ currentResult.agent_analysis?.executive_summary }}</p>
              <p><strong class="text-slate-100">Negociación:</strong> {{ currentResult.agent_analysis?.negotiation_tip }}</p>
            </div>

            <div v-if="currentResult.agent_analysis?.salvageable_parts?.length" class="pt-1">
              <div class="text-xs text-slate-400 mb-1.5">Piezas aprovechables</div>
              <div class="flex flex-wrap gap-1.5">
                <span
                  v-for="(part, idx) in currentResult.agent_analysis.salvageable_parts"
                  :key="idx"
                  class="px-2.5 py-1 rounded-md text-xs bg-slate-950 border border-slate-800 text-slate-300"
                >
                  {{ part }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <div class="lg:col-span-12 bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold">
              Evaluaciones recientes
              <span class="text-xs font-normal text-slate-400">
                ({{ filteredEvaluations.length }} de {{ evaluations.length }})
              </span>
            </h2>
            <div class="flex items-center gap-3">
              <button
                v-if="hasActiveFilters"
                type="button"
                @click="resetFilters"
                class="text-xs text-indigo-300 hover:text-indigo-200 underline cursor-pointer"
              >
                Limpiar filtros
              </button>
              <button
                type="button"
                @click="exportCsv"
                :disabled="exportingCsv || !evaluations.length"
                class="px-2.5 py-1 rounded-md text-xs font-medium bg-slate-950 hover:bg-slate-800 border border-slate-700 text-slate-200 disabled:opacity-40 transition cursor-pointer"
                title="Descargar historial filtrado en CSV"
              >
                {{ exportingCsv ? 'Descargando...' : 'Exportar CSV' }}
              </button>
            </div>
          </div>

          <div class="flex flex-col sm:flex-row gap-2">
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Buscar marca, modelo, daño o nota (ej. A56, G71, display, Allende)..."
              class="flex-1 rounded-lg bg-slate-950 border border-slate-700 px-3 py-1.5 text-xs placeholder:text-slate-500"
            />
            <select
              v-model="purchaseFilter"
              class="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs text-slate-200"
            >
              <option value="TODOS">Todos los estados</option>
              <option value="pendiente">Pendiente</option>
              <option value="comprado">Comprado</option>
              <option value="vendido">Vendido</option>
              <option value="cerrado">Cerrado</option>
            </select>
            <select
              v-model="lockFilter"
              class="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs text-slate-200"
            >
              <option value="TODOS">Todos los bloqueos</option>
              <option value="libre">Libre</option>
              <option value="operador">Operador</option>
              <option value="cuenta_google_icloud">Cuenta Google / iCloud</option>
              <option value="reporte_imei">Reporte IMEI</option>
            </select>
          </div>

          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="opt in verdictFilterOptions"
              :key="opt.key"
              type="button"
              @click="verdictFilter = opt.key"
              class="px-2.5 py-1 rounded-full text-xs border transition cursor-pointer"
              :class="
                verdictFilter === opt.key
                  ? 'bg-indigo-600/25 border-indigo-400/50 text-indigo-200 font-medium'
                  : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-slate-200'
              "
            >
              {{ opt.label }} ({{ opt.count }})
            </button>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
              <thead class="text-xs text-slate-400 border-b border-slate-800">
                <tr>
                  <th class="py-2 pr-3">Equipo</th>
                  <th class="py-2 px-3">Pedido</th>
                  <th class="py-2 px-3">Oferta máx.</th>
                  <th class="py-2 px-3">Veredicto</th>
                  <th class="py-2 pl-2 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/70">
                <tr
                  v-for="item in filteredEvaluations"
                  :key="item.id"
                  @click="selectEvaluation(item)"
                  class="cursor-pointer transition hover:bg-slate-800/50"
                  :class="currentResult?.id === item.id ? 'bg-slate-800/70' : ''"
                >
                  <td class="py-2.5 pr-3 font-medium">
                    <div class="flex flex-wrap items-center gap-1.5">
                      <span>{{ item.brand }} {{ item.model }}</span>
                      <span
                        class="px-1.5 py-0.5 rounded-full text-[10px] font-medium border"
                        :class="lockBadge(item.lock_status).class"
                      >
                        {{ lockBadge(item.lock_status).label }}
                      </span>
                      <span
                        class="px-1.5 py-0.5 rounded-full text-[10px] font-medium border"
                        :class="purchaseBadge(item.purchase_status).class"
                      >
                        {{ purchaseBadge(item.purchase_status).label }}
                        <template v-if="item.purchase_status === 'comprado' && item.paid_price !== null">
                          {{ formatMxn(item.paid_price) }}
                        </template>
                        <template v-else-if="item.purchase_status === 'vendido' && item.sold_price !== null">
                          {{ formatMxn(item.sold_price) }}
                        </template>
                      </span>
                      <span
                        v-if="receptionCheckedCount(item) > 0"
                        class="px-1.5 py-0.5 rounded-full text-[10px] font-medium border bg-slate-800 text-slate-300 border-slate-700"
                        title="Checklist de recepción"
                      >
                        Check {{ receptionCheckedCount(item) }}/5
                      </span>
                    </div>
                    <span class="block text-xs text-slate-400 truncate max-w-md">
                      {{ item.reception_notes || item.damage_description }}
                    </span>
                  </td>
                  <td class="py-2.5 px-3 text-slate-300 whitespace-nowrap">
                    {{ isQuoteItem(item) ? 'Cotizar' : formatMxn(item.asking_price) }}
                  </td>
                  <td class="py-2.5 px-3 text-emerald-400 font-medium whitespace-nowrap">
                    {{ formatMxn(item.max_recommended_offer) }}
                  </td>
                  <td class="py-2.5 px-3 whitespace-nowrap">
                    <span
                      class="px-2 py-0.5 rounded-full text-xs font-semibold border"
                      :class="verdictBadgeClass(item.verdict)"
                    >
                      {{ item.verdict }}
                    </span>
                  </td>
                  <td class="py-2.5 pl-2 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                      <select
                        :value="item.purchase_status || 'pendiente'"
                        :disabled="updatingStatusId === item.id"
                        @click.stop
                        @change="updatePurchaseStatus(item, $event.target.value)"
                        class="rounded-md border px-2 py-1 text-xs font-medium cursor-pointer focus:outline-none"
                        :class="statusSelectClass(item.purchase_status)"
                        title="Cambiar estado de compra"
                      >
                        <option value="pendiente" class="bg-slate-900 text-amber-200">Pendiente</option>
                        <option value="comprado" class="bg-slate-900 text-emerald-200">Comprado</option>
                        <option value="vendido" class="bg-slate-900 text-sky-200">Vendido</option>
                        <option value="cerrado" class="bg-slate-900 text-slate-200">Cerrado</option>
                      </select>
                      <button
                        type="button"
                        @click.stop="loadIntoForm(item)"
                        class="px-2 py-1 rounded-md text-xs text-slate-300 hover:text-indigo-200 hover:bg-indigo-500/10 transition cursor-pointer"
                        title="Cargar en formulario"
                      >
                        Re-evaluar
                      </button>
                      <button
                        type="button"
                        @click.stop="deleteEvaluation(item)"
                        :disabled="deletingId === item.id"
                        class="px-2 py-1 rounded-md text-xs text-slate-400 hover:text-rose-300 hover:bg-rose-500/10 disabled:opacity-40 transition cursor-pointer"
                        title="Eliminar evaluación"
                      >
                        {{ deletingId === item.id ? '...' : 'Eliminar' }}
                      </button>
                    </div>
                  </td>
                </tr>
                <tr v-if="!filteredEvaluations.length">
                  <td colspan="5" class="py-4 text-center text-slate-500">
                    {{ evaluations.length ? 'Ningún equipo coincide con los filtros actuales.' : 'Aún no hay evaluaciones registradas.' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="lg:col-span-12 bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="text-base font-semibold">Catálogo de precios base y refacciones</h2>
              <p class="text-xs text-slate-400">
                Si un modelo está registrado aquí, el valuador prioriza tus costos reales de refacción y reventa.
              </p>
            </div>
            <span v-if="referenceSavedMsg" class="text-xs text-emerald-400 font-medium">
              {{ referenceSavedMsg }}
            </span>
          </div>

          <form @submit.prevent="saveReference" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-9 gap-2 items-end">
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Marca</label>
              <input v-model="refForm.brand" required placeholder="Samsung" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Modelo</label>
              <input v-model="refForm.model" required placeholder="Galaxy A30" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Capacidad</label>
              <input v-model="refForm.storage" placeholder="64 GB" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Display MXN</label>
              <input v-model="refForm.display_cost" type="number" min="0" step="any" placeholder="0" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Batería MXN</label>
              <input v-model="refForm.battery_cost" type="number" min="0" step="any" placeholder="0" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Tapa MXN</label>
              <input v-model="refForm.back_cover_cost" type="number" min="0" step="any" placeholder="0" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Reventa MXN</label>
              <input v-model="refForm.resale_price" type="number" min="0" step="any" required placeholder="1500" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div>
              <label class="block text-[11px] text-slate-400 mb-1">Piezas MXN</label>
              <input v-model="refForm.parts_value" type="number" min="0" step="any" placeholder="0" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs" />
            </div>
            <div class="flex items-center gap-1.5">
              <button
                type="submit"
                :disabled="savingReference"
                class="flex-1 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 px-3 py-1.5 text-xs font-medium transition cursor-pointer"
              >
                {{ savingReference ? '...' : 'Guardar' }}
              </button>
              <button
                type="button"
                @click="resetRefForm"
                class="rounded-lg bg-slate-950 hover:bg-slate-800 border border-slate-700 px-2.5 py-1.5 text-xs text-slate-300 transition cursor-pointer"
                title="Limpiar campos"
              >
                Limpiar
              </button>
            </div>
          </form>

          <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
              <thead class="text-slate-400 border-b border-slate-800">
                <tr>
                  <th class="py-2 pr-3">Modelo</th>
                  <th class="py-2 px-2">Display</th>
                  <th class="py-2 px-2">Batería</th>
                  <th class="py-2 px-2">Tapa</th>
                  <th class="py-2 px-2">Reventa</th>
                  <th class="py-2 px-2">Piezas</th>
                  <th class="py-2 pl-2 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/70">
                <tr
                  v-for="refItem in deviceReferences"
                  :key="refItem.id"
                  @click="editReference(refItem)"
                  class="cursor-pointer hover:bg-slate-800/50 transition"
                >
                  <td class="py-2 pr-3 font-medium text-slate-200">
                    {{ refItem.brand }} {{ refItem.model }}
                    <span v-if="refItem.storage" class="text-slate-400 font-normal">· {{ refItem.storage }}</span>
                  </td>
                  <td class="py-2 px-2 text-slate-300">{{ formatMxn(refItem.display_cost) }}</td>
                  <td class="py-2 px-2 text-slate-300">{{ formatMxn(refItem.battery_cost) }}</td>
                  <td class="py-2 px-2 text-slate-300">{{ formatMxn(refItem.back_cover_cost) }}</td>
                  <td class="py-2 px-2 text-emerald-400 font-medium">{{ formatMxn(refItem.resale_price) }}</td>
                  <td class="py-2 px-2 text-slate-300">{{ formatMxn(refItem.parts_value) }}</td>
                  <td class="py-2 pl-2 text-right whitespace-nowrap">
                    <button
                      type="button"
                      @click.stop="deleteReference(refItem)"
                      :disabled="deletingReferenceId === refItem.id"
                      class="px-2 py-1 rounded text-slate-400 hover:text-rose-300 hover:bg-rose-500/10 disabled:opacity-40 transition cursor-pointer"
                    >
                      {{ deletingReferenceId === refItem.id ? '...' : 'Eliminar' }}
                    </button>
                  </td>
                </tr>
                <tr v-if="!deviceReferences.length">
                  <td colspan="7" class="py-3 text-center text-slate-500">
                    Aún no hay modelos guardados en tu catálogo de referencia.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
