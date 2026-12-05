(function () {
  'use strict';
  const digitMap = {'0':'\u06f0','1':'\u06f1','2':'\u06f2','3':'\u06f3','4':'\u06f4','5':'\u06f5','6':'\u06f6','7':'\u06f7','8':'\u06f8','9':'\u06f9'};
  const digits = value => String(value).replace(/[0-9]/g, d => digitMap[d]);
  const datePattern = /\b(19|20)\d{2}[-/](0?[1-9]|1[0-2])[-/](0?[1-9]|[12]\d|3[01])(?:[ T](\d{1,2}:\d{2}(?::\d{2})?))?\b/g;

  function jalaliDate(match, year, month, day, time) {
    const y = Number(year + match.slice(2, 4));
    const m = Number(month);
    const d = Number(day);
    const dt = new Date(y, m - 1, d);
    if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d) return digits(match);
    const date = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
      year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(dt);
    return time ? date + '\u060c ' + digits(time) : date;
  }

  function localizeText(value) {
    return digits(value.replace(datePattern, jalaliDate));
  }

  function shouldSkip(node) {
    const parent = node.parentElement;
    return !parent || !!parent.closest('script,style,noscript,textarea,input,select,option,code,pre,[contenteditable="true"],[data-no-localize]');
  }

  function processTextNode(node) {
    if (shouldSkip(node)) return;
    const original = node.nodeValue;
    const localized = localizeText(original);
    if (localized !== original) node.nodeValue = localized;
  }

  function scan(root) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(processTextNode);
  }

  function start() {
    scan(document.body);
    const observer = new MutationObserver(records => {
      for (const record of records) {
        if (record.type === 'characterData') processTextNode(record.target);
        for (const node of record.addedNodes) {
          if (node.nodeType === Node.TEXT_NODE) processTextNode(node);
          else if (node.nodeType === Node.ELEMENT_NODE && !node.matches('script,style,noscript,textarea,input,select,option,code,pre,[data-no-localize]')) scan(node);
        }
      }
    });
    observer.observe(document.body, {subtree:true, childList:true, characterData:true});
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
  else start();
})();