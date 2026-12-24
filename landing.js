const roles = document.querySelector('.role-list');
const tabs = [...roles.querySelectorAll('a')];
const panels = tabs.map(tab => document.getElementById(tab.hash.slice(1)));

function selectRole(index, focus = false) {
  const changesRole = tabs[index].getAttribute('aria-selected') === 'false';
  tabs.forEach((tab, tabIndex) => {
    const selected = index === tabIndex;
    tab.setAttribute('aria-selected', String(selected));
    tab.tabIndex = selected ? 0 : -1;
    panels[tabIndex].hidden = !selected;
    if (!selected) panels[tabIndex].classList.remove('switching');
  });
  if (changesRole) panels[index].classList.add('switching');
  if (focus) tabs[index].focus();
}

roles.setAttribute('role', 'tablist');
tabs.forEach((tab, index) => {
  tab.id = panels[index].id + '-tab';
  tab.setAttribute('role', 'tab');
  tab.setAttribute('aria-controls', panels[index].id);
  panels[index].setAttribute('role', 'tabpanel');
  panels[index].setAttribute('aria-labelledby', tab.id);
  panels[index].tabIndex = 0;
  tab.addEventListener('click', event => {
    event.preventDefault();
    selectRole(index);
  });
  tab.addEventListener('keydown', event => {
    const destinations = {
      ArrowLeft: (index + tabs.length - 1) % tabs.length,
      ArrowRight: (index + 1) % tabs.length,
      Home: 0,
      End: tabs.length - 1,
      ' ': index,
    };
    if (!Object.hasOwn(destinations, event.key)) return;
    event.preventDefault();
    selectRole(destinations[event.key], true);
  });
});
selectRole(Math.max(0, tabs.findIndex(tab => tab.hash === location.hash)));

const previewStage = document.querySelector('.preview-stage');
const previewDialog = document.querySelector('.preview-dialog');
if (typeof previewDialog.showModal === 'function') {
  const enlargedImage = previewDialog.querySelector('img');
  const previewTitle = previewDialog.querySelector('h2');
  for (const link of previewStage.querySelectorAll('a')) {
    link.setAttribute('aria-haspopup', 'dialog');
    link.addEventListener('click', event => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      previewTitle.textContent = link.dataset.previewTitle;
      enlargedImage.alt = link.querySelector('img').alt;
      enlargedImage.src = link.href;
      previewDialog.showModal();
    });
  }
}

const motion = matchMedia('(prefers-reduced-motion: no-preference)');
if ('IntersectionObserver' in window) {
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      if (motion.matches) entry.target.classList.add('entered-view');
      observer.unobserve(entry.target);
    }
  }, { threshold: .15 });
  document.querySelectorAll('[data-reveal]').forEach(element => observer.observe(element));
}

const spotlight = matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
function resetSpotlight() {
  previewStage.style.removeProperty('--light-x');
  previewStage.style.removeProperty('--light-y');
}
previewStage.addEventListener('pointermove', event => {
  if (!spotlight.matches || event.pointerType !== 'mouse') return;
  const bounds = previewStage.getBoundingClientRect();
  previewStage.style.setProperty('--light-x', (event.clientX - bounds.left) + 'px');
  previewStage.style.setProperty('--light-y', (event.clientY - bounds.top) + 'px');
});
previewStage.addEventListener('pointerleave', resetSpotlight);
spotlight.addEventListener('change', resetSpotlight);
const heroTabs=[...document.querySelectorAll('.hero-audience-tabs [role=tab]')];
function selectHero(index,focus=false){heroTabs.forEach((tab,i)=>{tab.setAttribute('aria-selected',String(i===index));tab.tabIndex=i===index?0:-1;document.getElementById(tab.getAttribute('aria-controls')).hidden=i!==index;});if(focus)heroTabs[index].focus();}
heroTabs.forEach((tab,index)=>{tab.addEventListener('click',()=>selectHero(index));tab.addEventListener('keydown',event=>{const keys={ArrowLeft:(index+heroTabs.length-1)%heroTabs.length,ArrowRight:(index+1)%heroTabs.length,Home:0,End:heroTabs.length-1};if(Object.hasOwn(keys,event.key)){event.preventDefault();selectHero(keys[event.key],true);}});});

const tourLanguageData=document.getElementById('tour-language-data');
if(tourLanguageData){
 const variants=JSON.parse(tourLanguageData.textContent), section=document.getElementById('product-tour'), video=section.querySelector('video'), transcript=section.querySelector('details p');
 section.querySelectorAll('[data-tour-language]').forEach(button=>button.addEventListener('click',()=>{
  const language=button.dataset.tourLanguage, variant=variants[language];if(!variant)return;
  video.pause();video.querySelector('source').src=variant.video;
  video.querySelectorAll('track').forEach(track=>track.remove());
  const track=document.createElement('track');track.kind='captions';track.srclang=language;track.label=variant.label;track.src=variant.captions;track.default=true;video.append(track);
  video.lang=language;transcript.lang=language;transcript.textContent=variant.transcript;video.load();
  section.querySelectorAll('[data-tour-language]').forEach(item=>item.setAttribute('aria-pressed',String(item===button)));
  document.getElementById('tour-language-status').textContent=language==='mr'?'मराठी निवेदन निवडले आहे. पाहण्यासाठी प्ले दाबा.':variant.label+' narration selected. Press play to watch.';
 }));
}
