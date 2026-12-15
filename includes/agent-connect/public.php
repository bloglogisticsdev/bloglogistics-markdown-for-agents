<?php
/** Agent Connect public endpoints, bundled module. GPL-3.0-or-later. */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/content.php';
final class BL_MFA_AC_Public {
    const VERSION = '0.4.0';
    const PROTOCOL = '2025-11-25';
    const ROOT = '/.well-known/';
    public static function url($path = '/') { return home_url($path); }
    public static function host() { return strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)); }
    public static function name() { return self::is_bloglogistics() ? 'BlogLogistics' : (get_bloginfo('name') ?: self::host()); }
    public static function is_bloglogistics() { return preg_replace('/^www\./','',self::host()) === 'bloglogistics.com'; }
    public static function server_name() { return implode('.', array_reverse(explode('.', preg_replace('/^www\./', '', self::host())))).'/public-content'; }
    public static function docs() { return self::url('/.well-known/bloglogistics-agent-docs.md'); }
    public static function instructions() { return 'Search published Markdown companions listed in llms.txt by keywords. Results include excerpts and source URLs. Live HTML is authoritative for current information and interactive actions. No authentication is required.'; }
    public static function metadata() { return ['instructions'=>self::instructions(),'endpoint'=>self::url('/.well-known/search').'?q={query}','method'=>'GET','documentation'=>self::docs()]; }
    public static function head() {
        foreach (self::metadata() as $key=>$value) echo '<meta name="agent:'.esc_attr($key).'" content="'.esc_attr($value).'">'."\n";
    }
    public static function script() {
        wp_enqueue_script('blac-webmcp', plugins_url('assets/agent-connect-webmcp.js', BLOGLOGISTICS_MFA_FILE), [], self::VERSION, true);
        wp_add_inline_script('blac-webmcp', 'window.BLMFAAgentConnectConfig='.wp_json_encode(['search'=>self::url('/.well-known/search'),'docs'=>self::docs(),'directory'=>self::url('/.well-known/bloglogistics-api/documents'),'document'=>self::url('/.well-known/bloglogistics-api/document')], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';', 'before');
    }
    public static function path() { return (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH); }
    public static function known($p) {
        return in_array($p, ['/mcp','/mcp/server-card','/.well-known/search','/.well-known/api-catalog','/.well-known/openapi.json','/.well-known/bloglogistics-agent-docs.md','/.well-known/bloglogistics-api/search','/.well-known/bloglogistics-api/health','/.well-known/bloglogistics-api/documents','/.well-known/bloglogistics-api/document','/.well-known/agent-skills/index.json','/.well-known/mcp/server-card.json','/.well-known/ai-catalog.json','/.well-known/poppy.json'], true) || strpos($p,'/.well-known/agent-skills/')===0;
    }
    public static function mark() { if (self::known(self::path()) && !defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true); }
    public static function send($body, $type='application/json', $status=200, $headers=[]) {
        status_header($status);
        header('Content-Type: '.$type.'; charset=utf-8', true);
        header('Cache-Control: no-store', true);
        header('X-Content-Type-Options: nosniff', true);
        foreach ($headers as $key=>$value) header($key.': '.$value,true);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD' && $status !== 204 && $status !== 202) echo is_string($body) ? $body : wp_json_encode($body,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    public static function error($message,$status=400) { self::send(['error'=>$message],'application/json',$status); }
    public static function text($s) {
        $s = html_entity_decode(wp_strip_all_tags(strip_shortcodes((string)$s),true),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $s = preg_replace('/[\x00-\x1F\x7F]+/u',' ',$s);
        return trim(preg_replace('/\s+/u',' ',$s));
    }
    public static function md($s) { return str_replace(['\\','`','*','_','[',']','<','>','#','|'],['\\\\','\\`','\\*','\\_','\\[','\\]','&lt;','&gt;','\\#','\\|'],self::text($s)); }
    public static function valid_query($q) { return is_string($q) && strlen($q)<=240 && trim($q)!=='' && sanitize_text_field($q)!==''; }
    public static function search($q,$lang='') { return BL_MFA_AC_Content::search($q,$lang); }
    public static function markdown($q,$results,$lang='') {
        $out='# Search results for: '.self::md($q)."\n\n";
        if ($lang!=='') $out.='Language: '.self::md($lang)."\n\n";
        $out.="Sources: public Markdown companions listed in ".self::url('/llms.txt').". The live HTML pages are authoritative for current information and interactive actions.\n\n";
        if (!$results) return $out."No matching listed Markdown documents. Try shorter keywords or another language.\n";
        foreach ($results as $r) {
            $out.='## '.self::md($r['title'])."\n\n";
            if ($r['language']!=='') $out.='Language: '.self::md($r['language'])."\n";
            if ($r['section']!=='') $out.='Section: '.self::md($r['section'])."\n";
            $out.='Live source: '.$r['url']."\nMarkdown: ".$r['markdown_url']."\n\n";
            if ($r['description']!=='') $out.='Description: '.self::md($r['description'])."\n\n";
            if ($r['excerpt']!=='') $out.='Excerpt: '.self::md($r['excerpt'])."\n\n";
        }
        return $out;
    }
    public static function get_lang() { $lang=isset($_GET['lang']) && is_string($_GET['lang']) ? wp_unslash($_GET['lang']) : (isset($_GET['lang'])?'!':''); if (!BL_MFA_AC_Content::language_ok($lang)) self::error('Invalid language tag'); return $lang; }
    public static function require_index() { if (!BL_MFA_AC_Content::snapshot()['available']) self::error('Public llms.txt content index unavailable',503); }
    public static function skills() {
        if (!self::is_bloglogistics()) return ['public-site-discovery'=>['Find and verify published site information.','Use the live llms.txt directory and search for relevant documents. Cite the live source and do not invent services or commitments.']];
        return [
            'bloglogistics-discovery'=>['Find and verify public information about BlogLogistics.','Use the current llms.txt directory, choose the requested language, search a specific topic, and retrieve the Markdown companion. Cite the corresponding live HTML source, which is authoritative for current information. Preserve the spelling BlogLogistics and avoid inventing services, pricing or availability.'],
            'wordpress-stewardship'=>['Find public WordPress hosting and stewardship information.','Search for WordPress, hosting, maintenance or stewardship. Read the published companion for accountable oversight, controlled change and operational continuity. Verify the live page before describing current services. Do not claim service levels, prices or commitments unless explicitly published.'],
            'strategic-web-presence'=>['Locate public information about web presence and digital strategy.','Search for strategic web presence or digital architecture. Consult the published documents for information hierarchy, language, user journeys, credibility and durable architecture. Verify current service descriptions at the live source.'],
            'digital-signal-integrity'=>['Locate public resources about digital positioning and signal integrity.','Search for digital positioning, signal integrity, credibility and context. Read the current published description; do not equate this work with promotion, traffic generation or short-term visibility.'],
            'digital-risk-advisory'=>['Locate public digital risk, security and privacy resources.','Search for digital risk, privacy or security. Consult the current public documents and recognise that restraint, postponement or no change may be appropriate. Cite the live source; informational self-assessments are not private assessments or legal advice.']
        ];
    }
    public static function skill_body($name,$data) {
        return "---\nname: $name\ndescription: ".wp_json_encode($data[0],JSON_UNESCAPED_UNICODE)."\n---\n\n# ".$data[0]."\n\n".$data[1]."\n\nSearch endpoint: ".self::metadata()['endpoint']."\n\nCurrent content directory: ".self::url('/llms.txt')."\n\nDocument index API: ".self::url('/.well-known/bloglogistics-api/documents')."\n\nRetrieve a listed Markdown URL with the document API. Live HTML is authoritative for current information and interactive actions.\n\nDocumentation: ".self::docs()."\n\nOnly read public content. Do not submit forms, request credentials or change website data.\n";
    }
    public static function skills_index() {
        $items=[]; foreach (self::skills() as $name=>$data) $items[]=['name'=>$name,'type'=>'skill-md','description'=>$data[0],'url'=>self::url('/.well-known/agent-skills/'.$name.'/SKILL.md'),'digest'=>'sha256:'.hash('sha256',self::skill_body($name,$data))];
        return ['$schema'=>'https://schemas.agentskills.io/discovery/0.2.0/schema.json','skills'=>$items];
    }
    public static function documentation() {
        $s="---\nagent:\n"; foreach(self::metadata() as $k=>$v) $s.='  '.$k.': '.wp_json_encode($v,JSON_UNESCAPED_SLASHES)."\n";
        return $s."---\n\n# Public agent API\n\nRead-only keyword search of the live llms.txt publication directory and its locally stored public Markdown companions. Search returns up to eight results with language, section, description, excerpt, Markdown URL and live source URL. The live HTML pages are authoritative for current information and interactive actions. No semantic search, account access, or mutations.\n\n- Markdown search: ".self::metadata()['endpoint']."\n- JSON search: ".self::url('/.well-known/bloglogistics-api/search')."?q={query}\n- Current publication directory: ".self::url('/llms.txt')."\n- JSON document directory: ".self::url('/.well-known/bloglogistics-api/documents')."\n- Retrieve a listed Markdown companion: ".self::url('/.well-known/bloglogistics-api/document')."?url={markdown_url}\n- Optional lang parameter for search and directory (e.g. en-CA, fr-FR, de-DE, es-ES, nl-NL).\n- OpenAPI: ".self::url('/.well-known/openapi.json')."".(BL_MFA_AC_Admin::enabled('mcp') ? "\n- MCP: ".self::url('/mcp')." (stateless Streamable HTTP, JSON responses, protocol ".self::PROTOCOL.", no SSE)" : "")."\n- Health: ".self::url('/.well-known/bloglogistics-api/health')."\n\nQueries must be non-empty, at most 240 UTF-8 bytes. Only documents listed in llms.txt, present and readable under the configured public web root, are included. Changes are read on each request. No credentials needed. Follow the site's published access policies.\n";
    }
    public static function catalog() {
        return ['linkset'=>[['anchor'=>self::url('/.well-known/bloglogistics-api/'),'service-desc'=>[['href'=>self::url('/.well-known/openapi.json'),'type'=>'application/json']],'service-doc'=>[['href'=>self::docs(),'type'=>'text/markdown']],'status'=>[['href'=>self::url('/.well-known/bloglogistics-api/health'),'type'=>'application/json']]]]];
    }
    public static function openapi() {
        $q=['name'=>'q','in'=>'query','required'=>true,'description'=>'Non-empty keyword query, maximum 240 UTF-8 bytes.','schema'=>['type'=>'string','minLength'=>1,'maxLength'=>240]];
        $lang=['name'=>'lang','in'=>'query','required'=>false,'description'=>'Language tag or primary subtag, e.g. fr-FR or fr.','schema'=>['type'=>'string','maxLength'=>35]];
        $url=['name'=>'url','in'=>'query','required'=>true,'description'=>'Exact same-origin Markdown URL listed in llms.txt.','schema'=>['type'=>'string','format'=>'uri','maxLength'=>2048]];
        $props=['title'=>['type'=>'string'],'url'=>['type'=>'string','format'=>'uri'],'markdown_url'=>['type'=>'string','format'=>'uri'],'language'=>['type'=>'string'],'section'=>['type'=>'string'],'description'=>['type'=>'string']];
        $doc=['type'=>'object','required'=>array_keys($props),'properties'=>$props];
        $props['excerpt']=['type'=>'string']; $result=['type'=>'object','required'=>array_keys($props),'properties'=>$props];
        $response=['type'=>'object','required'=>['query','language','results'],'properties'=>['query'=>['type'=>'string'],'language'=>['type'=>'string'],'results'=>['type'=>'array','maxItems'=>8,'items'=>$result]]];
        $directory=['type'=>'object','properties'=>['index_url'=>['type'=>'string','format'=>'uri'],'documents'=>['type'=>'array','maxItems'=>300,'items'=>$doc],'count'=>['type'=>'integer'],'limited'=>['type'=>'boolean']]];
        $health=['type'=>'object','properties'=>['status'=>['type'=>'string'],'version'=>['type'=>'string'],'content_index'=>['type'=>'object','properties'=>['available'=>['type'=>'boolean'],'listed'=>['type'=>'integer'],'indexed'=>['type'=>'integer'],'missing'=>['type'=>'integer'],'skipped'=>['type'=>'integer'],'limited'=>['type'=>'boolean']]]]];
        $op=function($id,$summary,$mime,$schema,$params=[]) { $o=['operationId'=>$id,'summary'=>$summary,'responses'=>['200'=>['description'=>'Success','content'=>[$mime=>['schema'=>$schema]]],'400'=>['description'=>'Invalid input'],'404'=>['description'=>'Document not found'],'405'=>['description'=>'Method not allowed'],'503'=>['description'=>'Content directory unavailable']]]; if($params)$o['parameters']=$params; return ['get'=>$o]; };
        return ['openapi'=>'3.1.0','info'=>['title'=>'Public Markdown API','version'=>self::VERSION],'servers'=>[['url'=>untrailingslashit(self::url())]],'paths'=>['/.well-known/search'=>$op('searchMarkdown','Search public Markdown companions','text/markdown',['type'=>'string'],[$q,$lang]),'/.well-known/bloglogistics-api/search'=>$op('searchPublicContent','Search public Markdown companions as JSON','application/json',$response,[$q,$lang]),'/.well-known/bloglogistics-api/documents'=>$op('listPublicDocuments','List published Markdown companions','application/json',$directory,[$lang]),'/.well-known/bloglogistics-api/document'=>$op('getPublicDocument','Retrieve a listed Markdown companion','text/markdown',['type'=>'string'],[$url]),'/.well-known/bloglogistics-api/health'=>$op('health','Check availability','application/json',$health)]];
    }
    public static function card($modern=false) {
        if ($modern) return ['$schema'=>'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json','name'=>self::server_name(),'version'=>self::VERSION,'description'=>'Search public site content.','title'=>'Agent Connect','websiteUrl'=>self::docs(),'remotes'=>[['type'=>'streamable-http','url'=>self::url('/mcp'),'supportedProtocolVersions'=>[self::PROTOCOL]]]];
        return ['serverInfo'=>['name'=>self::server_name(),'version'=>self::VERSION],'description'=>'Read-only public content search','transport'=>['type'=>'streamable-http','url'=>self::url('/mcp')],'capabilities'=>['tools'=>(object)[]],'protocolVersion'=>self::PROTOCOL];
    }
    public static function ard() {
        $prefix='urn:air:'.preg_replace('/^www\./','',self::host()).':';
        return ['specVersion'=>'1.0','host'=>['displayName'=>self::name(),'documentationUrl'=>self::docs()],'entries'=>array_values(array_filter([
            ['identifier'=>$prefix.'api:public-search','displayName'=>'Public search API','type'=>'application/json','url'=>self::url('/.well-known/openapi.json'),'description'=>'Keyword search and retrieval of public Markdown companions listed in llms.txt.','representativeQueries'=>['Find published information','Search public services','Find website privacy information']],
            BL_MFA_AC_Admin::enabled('mcp') ? ['identifier'=>$prefix.'mcp:public-content','displayName'=>'Read-only MCP server','type'=>'application/mcp-server-card+json','url'=>self::url('/mcp/server-card'),'description'=>'Agent tools for public content discovery.','representativeQueries'=>['Search site using MCP','Discover public documentation']] : null
        ]))];
    }
    public static function tools() {
        $annotations=['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false];
        $lang=['type'=>'string','maxLength'=>35,'description'=>'Optional language tag, e.g. en-CA or fr.'];
        return [
            ['name'=>'search_bloglogistics','description'=>'Search public Markdown companions listed in llms.txt. Returns excerpts and live source URLs.','inputSchema'=>['type'=>'object','properties'=>['query'=>['type'=>'string','minLength'=>1,'maxLength'=>240],'lang'=>$lang],'required'=>['query'],'additionalProperties'=>false],'annotations'=>$annotations],
            ['name'=>'list_bloglogistics_documents','description'=>'List currently published Markdown companions, with language, section, title and description.','inputSchema'=>['type'=>'object','properties'=>['lang'=>$lang],'additionalProperties'=>false],'annotations'=>$annotations],
            ['name'=>'get_bloglogistics_document','description'=>'Read the full content of a listed Markdown URL. Live HTML remains authoritative.','inputSchema'=>['type'=>'object','properties'=>['url'=>['type'=>'string','format'=>'uri','maxLength'=>2048]],'required'=>['url'],'additionalProperties'=>false],'annotations'=>$annotations],
            ['name'=>'get_agent_documentation','description'=>'Get public API and agent integration documentation.','inputSchema'=>['type'=>'object','properties'=>(object)[],'additionalProperties'=>false],'annotations'=>$annotations]
        ];
    }
    public static function rpc_error($id,$code,$message,$status=200) { self::send(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>$code,'message'=>$message]],'application/json',$status); }
    public static function mcp() {
        $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
        $origin=$_SERVER['HTTP_ORIGIN'] ?? '';
        $site=wp_parse_url(self::url()); $expected=$site['scheme'].'://'.$site['host'].(isset($site['port'])?':'.$site['port']:'');
        if ($origin!=='' && $origin!==$expected) self::error('Origin not permitted',403);
        $request_host=strtolower($_SERVER['HTTP_HOST'] ?? '');
        $expected_host=strtolower($site['host'].(isset($site['port'])?':'.$site['port']:''));
        if ($request_host!==$expected_host) self::error('Host not permitted',403);
        if ($method!=='POST') self::send(['error'=>'Use POST; no SSE stream.'],'application/json',405,['Allow'=>'POST']);
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')!==0) self::error('Content-Type must be application/json',415);
        if (!empty($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) && $_SERVER['HTTP_MCP_PROTOCOL_VERSION']!==self::PROTOCOL) self::error('Unsupported MCP protocol version',400);
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>16384) self::error('Request too large',413);
        $raw=file_get_contents('php://input',false,null,0,16385);
        if (strlen($raw)>16384) self::error('Request too large',413);
        $m=json_decode($raw,true,32); if (json_last_error()!==JSON_ERROR_NONE) self::rpc_error(null,-32700,'Parse error',400);
        if (!is_array($m) || ($m['jsonrpc'] ?? '')!=='2.0' || !is_string($m['method'] ?? null)) self::rpc_error(null,-32600,'Invalid Request',400);
        $id=$m['id'] ?? null;
        if (array_key_exists('id',$m) && !is_string($id) && !is_int($id)) self::rpc_error(null,-32600,'Invalid request id',400);
        if (!array_key_exists('id',$m)) self::send('','application/json',202);
        $p=$m['params'] ?? []; if (!is_array($p)) self::rpc_error($id,-32602,'Invalid params');
        switch ($m['method']) {
            case 'initialize':
                if (!is_string($p['protocolVersion'] ?? null)) self::rpc_error($id,-32602,'protocolVersion required');
                $r=['protocolVersion'=>self::PROTOCOL,'capabilities'=>['tools'=>(object)[]],'serverInfo'=>['name'=>self::server_name(),'version'=>self::VERSION],'instructions'=>self::instructions()]; break;
            case 'ping': $r=(object)[]; break;
            case 'tools/list': $r=['tools'=>self::tools()]; break;
            case 'tools/call':
                $args=$p['arguments'] ?? []; if (!is_array($args)) self::rpc_error($id,-32602,'Invalid arguments');
                $name=$p['name'] ?? ''; $isError=false;
                if ($name==='search_bloglogistics' || $name==='list_bloglogistics_documents') {
                    $lang=array_key_exists('lang',$args)?$args['lang']:'';
                    if (!BL_MFA_AC_Content::language_ok($lang)) self::rpc_error($id,-32602,'Invalid language tag');
                    if ($name==='search_bloglogistics') {
                        $q=$args['query'] ?? null; if (!self::valid_query($q) || array_diff(array_keys($args),['query','lang'])) self::rpc_error($id,-32602,'Supply a non-empty query up to 240 bytes and optional lang');
                        $q=sanitize_text_field($q);
                    } elseif (array_diff(array_keys($args),['lang'])) self::rpc_error($id,-32602,'Unknown arguments');
                    if (!BL_MFA_AC_Content::snapshot()['available']) { $text='Public llms.txt content index unavailable.'; $isError=true; }
                    else $text=$name==='search_bloglogistics'?self::markdown($q,self::search($q,$lang),$lang):wp_json_encode(BL_MFA_AC_Content::directory($lang),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($name==='get_bloglogistics_document') {
                    $url=$args['url'] ?? null;
                    if (!is_string($url) || strlen($url)>2048 || count($args)!==1) self::rpc_error($id,-32602,'Supply a listed Markdown URL');
                    $doc=BL_MFA_AC_Content::document($url);
                    if (!$doc) { $text='Listed public document unavailable.'; $isError=true; }
                    else $text=$doc['body'];
                } elseif ($name==='get_agent_documentation' && !$args) $text=self::documentation();
                else self::rpc_error($id,-32602,'Unknown tool or invalid arguments');
                $r=['content'=>[['type'=>'text','text'=>$text]],'isError'=>$isError]; break;
            default: self::rpc_error($id,-32601,'Method not found');
        }
        self::send(['jsonrpc'=>'2.0','id'=>$id,'result'=>$r]);
    }
    public static function route() {
        $p=self::path(); if (!self::known($p)) return;
        if (in_array($p,['/mcp','/mcp/server-card','/.well-known/mcp/server-card.json'],true) && !BL_MFA_AC_Admin::enabled('mcp')) self::error('MCP disabled',404);
        if ($p==='/mcp') self::mcp();
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET',['GET','HEAD'],true)) self::send(['error'=>'Method not allowed'],'application/json',405,['Allow'=>'GET, HEAD']);
        switch($p) {
            case '/.well-known/search': case '/.well-known/bloglogistics-api/search':
                $q=isset($_GET['q']) && is_string($_GET['q']) ? wp_unslash($_GET['q']) : null;
                if(!self::valid_query($q)) self::error('Provide a non-empty q parameter up to 240 bytes');
                $lang=self::get_lang(); self::require_index();
                $q=sanitize_text_field($q); $r=self::search($q,$lang);
                if($p==='/.well-known/search') self::send(self::markdown($q,$r,$lang),'text/markdown');
                self::send(['query'=>$q,'language'=>$lang,'results'=>$r]); break;
            case '/.well-known/bloglogistics-api/documents': $lang=self::get_lang(); self::require_index(); self::send(BL_MFA_AC_Content::directory($lang)); break;
            case '/.well-known/bloglogistics-api/document':
                $url=isset($_GET['url']) && is_string($_GET['url']) ? wp_unslash($_GET['url']) : null;
                if (!is_string($url) || strlen($url)>2048) self::error('Supply a listed Markdown URL');
                self::require_index(); $doc=BL_MFA_AC_Content::document($url); if (!$doc) self::error('Listed public document not found',404);
                self::send($doc['body'],'text/markdown'); break;
            case '/.well-known/bloglogistics-api/health':
                $s=BL_MFA_AC_Content::snapshot(); self::send(['status'=>$s['available']?'ok':'degraded','version'=>self::VERSION,'content_index'=>['available'=>$s['available'],'listed'=>$s['listed'],'indexed'=>count($s['documents']),'missing'=>$s['missing'],'skipped'=>$s['skipped'],'limited'=>$s['limited']]],'application/json',$s['available']?200:503); break;
            case '/.well-known/bloglogistics-agent-docs.md': self::send(self::documentation(),'text/markdown'); break;
            case '/.well-known/api-catalog': self::send(self::catalog(),'application/linkset+json'); break;
            case '/.well-known/openapi.json': self::send(self::openapi()); break;
            case '/.well-known/agent-skills/index.json': self::send(self::skills_index()); break;
            case '/.well-known/mcp/server-card.json': self::send(self::card()); break;
            case '/mcp/server-card': self::send(self::card(true),'application/mcp-server-card+json'); break;
            case '/.well-known/ai-catalog.json': self::send(self::ard(),'application/json',200,['Access-Control-Allow-Origin'=>'*']); break;
            case '/.well-known/poppy.json': self::send(['protocol_version'=>'0.1','organization'=>['name'=>self::name(),'domain'=>self::host()],'web'=>(object)[]]); break;
            default:
                if (preg_match('~^/\.well-known/agent-skills/([a-z0-9-]+)/SKILL\.md$~D',$p,$m)) { $skills=self::skills(); if(isset($skills[$m[1]])) self::send(self::skill_body($m[1],$skills[$m[1]]),'text/markdown'); }
                self::error('Not found',404);
        }
    }
}
