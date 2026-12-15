/* Register only when an actual browser WebMCP API exists. No polyfill or form submission. */
(() => {
  'use strict';
  const cfg = window.BLMFAAgentConnectConfig;
  const context = [document.modelContext, navigator.modelContext, window.toolManager].find(x => x && typeof x.registerTool === 'function');
  if (!cfg || !context) return;
  const read = async (url, accept = 'text/markdown') => {
    const response = await fetch(url, { credentials: 'omit', cache: 'no-store', headers: { Accept: accept } });
    if (!response.ok) throw new Error(`Public endpoint returned ${response.status}`);
    return { content: [{ type: 'text', text: await response.text() }] };
  };
  const tools = [{
    name: 'search_bloglogistics', description: 'Search public site Markdown companions with excerpts and source URLs.',
    inputSchema: { type: 'object', properties: { query: { type: 'string', minLength: 1, maxLength: 240 }, lang: {type:'string',maxLength:35} }, required: ['query'], additionalProperties: false },
    execute: async ({ query, lang }) => {
      if (typeof query !== 'string' || !query.trim() || new TextEncoder().encode(query).length > 240) throw new Error('Invalid query');
      const url = new URL(cfg.search, location.origin); url.searchParams.set('q', query); if (lang) url.searchParams.set('lang', lang); return read(url);
    }
  }, {
    name: 'list_bloglogistics_documents', description: 'List current public Markdown companions, optionally by language.',
    inputSchema: {type:'object',properties:{lang:{type:'string',maxLength:35}},additionalProperties:false},
    execute: async ({lang}={}) => { const url=new URL(cfg.directory,location.origin); if(lang) url.searchParams.set('lang',lang); return read(url,'application/json'); }
  }, {
    name: 'get_bloglogistics_document', description: 'Retrieve a public Markdown companion listed in llms.txt. Live HTML remains authoritative.',
    inputSchema: {type:'object',properties:{url:{type:'string',format:'uri',maxLength:2048}},required:['url'],additionalProperties:false},
    execute: async ({url}) => { const endpoint=new URL(cfg.document,location.origin); endpoint.searchParams.set('url',url); return read(endpoint); }
  }, {
    name: 'get_agent_documentation', description: 'Read public site agent integration documentation.',
    inputSchema: { type: 'object', properties: {}, additionalProperties: false },
    execute: async () => read(cfg.docs)
  }];
  for (const tool of tools) {
    try { Promise.resolve(context.registerTool(tool)).catch(error => console.warn('BlogLogistics WebMCP registration:', error)); }
    catch (error) { console.warn('BlogLogistics WebMCP registration:', error); }
  }
})();
