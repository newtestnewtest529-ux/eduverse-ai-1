export function applyTheme(data) {
  const value = data.effective_theme;
  document.documentElement.dataset.palette = ['violet', 'ocean', 'forest', 'slate'].includes(value.palette) ? value.palette : 'violet';
  document.documentElement.dataset.density = value.density === 'compact' ? 'compact' : 'comfortable';
  document.documentElement.dataset.textSize = value.text_size === 'large' ? 'large' : 'standard';
  window.portalTheme = data;
}
