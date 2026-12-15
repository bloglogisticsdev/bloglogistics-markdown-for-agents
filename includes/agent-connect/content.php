<?php
if (!defined('ABSPATH')) exit;
/** Reads only explicitly published, same-origin Markdown paths from the live llms.txt. */
final class BL_MFA_AC_Content {
    const MAX_INDEX = 524288;
    const MAX_DOC = 262144;
    const MAX_DOCS = 300;
    const MAX_TOTAL = 16777216;
    private static $snapshot = null;
    private static function root() {
        // An explicit absolute path can be set in wp-config.php for nonstandard installations.
        $candidates = defined('BLAC_PUBLIC_CONTENT_ROOT') ? [BLAC_PUBLIC_CONTENT_ROOT] : [BL_Markdown_For_Agents::agent_connect_public_root()];
        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || $candidate === '') continue;
            $root = realpath($candidate);
            if ($root && is_dir($root) && self::file($root, '/llms.txt')) return $root;
        }
        return null;
    }
    private static function file($root, $path) {
        if (!preg_match('~^/(?:[A-Za-z0-9][A-Za-z0-9_-]*/)*(?:[A-Za-z0-9][A-Za-z0-9_.-]*\.md|llms\.txt)$~D', $path)) return null;
        if (preg_match('~/(?:wp-admin|wp-includes|wp-content|private|protected|backups?|vendor|node_modules)(?:/|$)~i', $path)) return null;
        $full = rtrim($root, DIRECTORY_SEPARATOR).str_replace('/', DIRECTORY_SEPARATOR, $path);
        $real = realpath($full);
        // No symlink traversal, no paths outside the selected root, no non-regular files.
        if ($real === false || $real !== $full || !is_file($real) || !is_readable($real)) return null;
        return $real;
    }
    private static function read($file, $limit) {
        if (!$file) return null;
        $size = @filesize($file);
        if ($size === false || $size < 1 || $size > $limit) return null;
        $s = @file_get_contents($file, false, null, 0, $limit+1);
        if (!is_string($s) || strlen($s) > $limit || strpos($s, "\0") !== false || !preg_match('//u', $s)) return null;
        return $s;
    }
    public static function origin_path($url) {
        if (!is_string($url) || strlen($url)>2048) return null;
        $site = wp_parse_url(home_url()); $p = wp_parse_url($url);
        if (!is_array($p) || !is_array($site) || !isset($p['scheme'],$p['host'],$p['path']) || isset($p['user'],$p['pass']) || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) return null;
        if (strtolower($p['scheme']) !== strtolower($site['scheme']) || strtolower($p['host']) !== strtolower($site['host']) || ($p['port'] ?? null) !== ($site['port'] ?? null)) return null;
        return $p['path'];
    }
    public static function snapshot() {
        if (self::$snapshot !== null) return self::$snapshot;
        $s = ['available'=>false,'listed'=>0,'missing'=>0,'skipped'=>0,'limited'=>false,'documents'=>[]];
        $root = self::root();
        $index = $root ? self::read(self::file($root,'/llms.txt'),self::MAX_INDEX) : null;
        if ($index === null) return self::$snapshot = $s;
        $s['available']=true; $lang=''; $section=''; $seen=[]; $bytes=0;
        foreach (preg_split('/\R/u',$index) as $line) {
            if (preg_match('/^##\s+.*\(([a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8})*)\)\s*$/u',$line,$m)) { $lang=$m[1]; $section=''; continue; }
            if (preg_match('/^###\s+(.+)$/u',$line,$m)) { $section=trim($m[1]); continue; }
            if (!preg_match('~^\s*[-*+]\s+\[([^\]]+)\]\((https?://[^\s)]+)\)(?:\s*:\s*(.*))?\s*$~u',$line,$m)) continue;
            $path=self::origin_path($m[2]);
            if (!$path || !preg_match('/\.md$/D',$path) || isset($seen[$path])) continue;
            $seen[$path]=true; $s['listed']++;
            if ($s['listed'] > self::MAX_DOCS || $bytes>=self::MAX_TOTAL) { $s['limited']=true; $s['skipped']++; continue; }
            if (!BL_MFA_AC_Admin::include_path($path) || !apply_filters('blac_public_markdown_include',true,$path)) { $s['skipped']++; continue; }
            $file=self::file($root,$path);
            $body=self::read($file,self::MAX_DOC);
            if ($body===null) { $s['missing']++; continue; }
            if ($bytes+strlen($body)>self::MAX_TOTAL) { $s['limited']=true; $s['skipped']++; continue; }
            // Companion source page must correspond to its own path when declared. Other .md files may cite a separate same-origin page.
            $source=$m[2];
            if (preg_match('~^Source page:\s*\[[^\]]*\]\((https?://[^\s)]+)\)\s*$~mi',$body,$sm)) {
                $sp=self::origin_path($sm[1]);
                if ($sp && (substr($path,-9)!='/index.md' || $sp===substr($path,0,-8))) $source=$sm[1];
            }
            if ($source===$m[2] && substr($path,-9)==='/index.md') $source=home_url(substr($path,0,-8));
            $bytes+=strlen($body);
            $s['documents'][$path]=['title'=>trim($m[1]),'url'=>$source,'markdown_url'=>$m[2],'language'=>$lang,'section'=>$section,'description'=>trim($m[3] ?? ''),'body'=>$body];
        }
        return self::$snapshot=$s;
    }
    public static function language_ok($lang) { return is_string($lang) && ($lang==='' || preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D',$lang)) && strlen($lang)<=35; }
    private static function lang_matches($doc,$lang) { return $lang==='' || strcasecmp($doc['language'],$lang)===0 || (strpos($lang,'-')===false && stripos($doc['language'],$lang.'-')===0); }
    public static function metadata($d) { unset($d['body']); return $d; }
    public static function directory($lang='') {
        $s=self::snapshot(); $r=[];
        foreach ($s['documents'] as $d) if (self::lang_matches($d,$lang)) $r[]=self::metadata($d);
        return ['index_url'=>home_url('/llms.txt'),'documents'=>$r,'count'=>count($r),'limited'=>$s['limited']];
    }
    public static function document($url) {
        $p=self::origin_path($url); $s=self::snapshot();
        return $p && isset($s['documents'][$p]) ? $s['documents'][$p] : null;
    }
    private static function plain($s) {
        $s=preg_replace('~!?\[([^\]]*)\]\([^\n)]*\)~u','$1',$s);
        $s=preg_replace('~https?://[^\s]+~u',' ',$s);
        $s=preg_replace('/^\s*(?:#+\s*|[-*>]\s+|\d+\.\s+)/u','',$s);
        $s=str_replace(['**','__','`'],'',$s);
        return BL_MFA_AC_Public::text($s);
    }
    private static function terms($q) {
        preg_match_all('/[\p{L}\p{N}]+/u',$q,$m);
        $terms=array_slice(array_values(array_unique($m[0])),0,16);
        $stop=['a','an','the','and','or','of','for','to','in','on','is','what','how','de','la','le','les','des','du','et','un','une','en','pour','der','die','das','und','von','zu','mit','el','los','las','del','y','para','een','het','van','voor'];
        $filtered=array_values(array_filter($terms,function($t)use($stop){return !in_array(strtolower($t),$stop,true);}));
        return $filtered ?: $terms;
    }
    private static function matches($text,$term) { return preg_match_all('~'.preg_quote($term,'~').'~iu',$text,$m) ?: 0; }
    private static function clip($text,$limit) {
        if (preg_match('/^.{0,'.(int)$limit.'}/us',$text,$m) && $m[0]!==$text) return rtrim($m[0]).'…';
        return $text;
    }
    public static function search($q,$lang='') {
        $terms=self::terms($q); if (!$terms) return [];
        $s=self::snapshot(); $ranked=[];
        foreach ($s['documents'] as $d) {
            if (!self::lang_matches($d,$lang)) continue;
            $body=self::plain($d['body']); $score=0; $matched=0;
            foreach ($terms as $t) {
                $a=self::matches($d['title'],$t); $b=self::matches($d['description'],$t); $c=self::matches($body,$t);
                if ($a||$b||$c) { $matched++; $score+=min(2,$a)*14+min(3,$b)*7+min(12,$c); }
            }
            if (!$matched) continue;
            $score+=($matched/count($terms))*25;
            if (self::matches($d['title'],$q)) $score+=25;
            if (self::matches($d['description'],$q)) $score+=15;
            $best=''; $bestScore=-1;
            foreach (preg_split('/\R\s*\R/u',$d['body']) as $paragraph) {
                if (preg_match('/^\s*(?:#|Source page:|Live page reviewed:|The live HTML page is authoritative|!\[|\*\*Illustration:)/iu',$paragraph)) continue;
                $p=self::plain($paragraph); if (strlen($p)<45 || strcasecmp($p,self::plain($d['description']))===0) continue;
                $ps=0; foreach($terms as $t) $ps+=min(3,self::matches($p,$t))*3;
                if (self::matches($p,$q)) $ps+=6;
                if ($ps>$bestScore) { $best=$p; $bestScore=$ps; }
            }
            $r=self::metadata($d); $r['excerpt']=self::clip($bestScore>0?$best:($d['description']?:$best),520);
            $r['_score']=$score; $ranked[]=$r;
        }
        usort($ranked,function($a,$b){return ($b['_score']<=>$a['_score']) ?: strcmp($a['markdown_url'],$b['markdown_url']);});
        return array_map(function($r){unset($r['_score']);return $r;},array_slice($ranked,0,8));
    }
}
