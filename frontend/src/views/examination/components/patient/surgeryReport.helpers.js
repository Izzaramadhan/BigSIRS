/**
 * Fungsi murni untuk normalisasi, penyusunan payload, dan status draf Laporan Operasi.
 */

export function createEmptySurgeryReport() {
  return {
    pre_op_diagnosis: '',
    post_op_diagnosis: '',
    findings: ''
  };
}

export function normalizeSurgeryReportFromRecord(record) {
  const raw =
    record?.surgery_report ??
    record?.surgeries?.report ??
    record?.clinical_examination?.surgery_report ??
    null;

  if (raw === null || raw === undefined) {
    return {
      report: createEmptySurgeryReport(),
      isPersisted: false
    };
  }

  if (typeof raw === 'string') {
    const trimmed = raw.trim();
    return {
      report: {
        ...createEmptySurgeryReport(),
        findings: raw
      },
      isPersisted: trimmed.length > 0
    };
  }

  if (typeof raw === 'object') {
    const report = {
      pre_op_diagnosis: String(raw.pre_op_diagnosis ?? ''),
      post_op_diagnosis: String(raw.post_op_diagnosis ?? ''),
      findings: String(raw.findings ?? raw.report ?? raw.notes ?? '')
    };
    const hasContent =
      report.findings.trim().length > 0 ||
      report.pre_op_diagnosis.trim().length > 0 ||
      report.post_op_diagnosis.trim().length > 0;
    return {
      report,
      isPersisted: Boolean(raw.persisted ?? hasContent)
    };
  }

  return {
    report: createEmptySurgeryReport(),
    isPersisted: false
  };
}

export function buildSurgeryReportPayload(report = {}) {
  return {
    pre_op_diagnosis: String(report?.pre_op_diagnosis ?? '').trim(),
    post_op_diagnosis: String(report?.post_op_diagnosis ?? '').trim(),
    findings: String(report?.findings ?? '').trim()
  };
}

export function hasUnsavedSurgeryReportDraft(report, savedSnapshot = '', isPersisted = false) {
  const current = String(report?.findings ?? '');
  if (!isPersisted) {
    return current.trim().length > 0;
  }
  return current !== String(savedSnapshot ?? '');
}
