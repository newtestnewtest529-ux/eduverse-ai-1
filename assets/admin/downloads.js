async function downloadAssessmentReport(path, filename, button) {
  button.disabled = true;
  try {
    const response = await fetch('/api/v1' + path, {
      headers: { Authorization: 'Bearer ' + token, 'X-Tenant-Slug': tenant },
    });
    if (!response.ok) {
      throw new FormRequestError(await response.json().catch(() => ({})), 'The report could not be downloaded.');
    }
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (failure) {
    notify(failure.message);
  } finally {
    button.disabled = false;
  }
}

