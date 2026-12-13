<?php
$base = '/storage/emulated/0';
function jsonOut($a){header('Content-Type: application/json; charset=utf-8');echo json_encode($a,JSON_UNESCAPED_UNICODE);exit;}
function id3Decode($d){
  if($d==='') return '';
  $enc=ord($d[0]); $t=substr($d,1);
  if($enc==1){
    if(substr($t,0,2)==="\xff\xfe") return trim(mb_convert_encoding(substr($t,2),'UTF-8','UTF-16LE'),"\x00");
    if(substr($t,0,2)==="\xfe\xff") return trim(mb_convert_encoding(substr($t,2),'UTF-8','UTF-16BE'),"\x00");
    return trim(mb_convert_encoding($t,'UTF-8','UTF-16'),"\x00");
  }
  if($enc==2) return trim(mb_convert_encoding($t,'UTF-8','UTF-16BE'),"\x00");
  if($enc==3){ $p=strpos($t,"\x00"); if($p!==false)$t=substr($t,0,$p); return $t; }
  $p=strpos($t,"\x00"); if($p!==false)$t=substr($t,0,$p);
  return mb_convert_encoding($t,'UTF-8','ISO-8859-1');
}
function synchsafe($b){ return (ord($b[0])<<21)|(ord($b[1])<<14)|(ord($b[2])<<7)|ord($b[3]); }
function be32($b){ return (ord($b[0])<<24)|(ord($b[1])<<16)|(ord($b[2])<<8)|ord($b[3]); }
function le32($b){ return ord($b[0])|(ord($b[1])<<8)|(ord($b[2])<<16)|(ord($b[3])<<24); }

function parseId3v2($data){
  $r=array('title'=>null,'artist'=>null,'album'=>null,'cover'=>null,'mime'=>'image/jpeg');
  if(substr($data,0,3)!=='ID3') return array($r,null);
  $ver=ord($data[3]); $size=synchsafe(substr($data,6,4));
  $pos=10; $end=10+$size; $frames=array();
  if($ver>=3){
    while($pos+10<=$end){
      $fid=substr($data,$pos,4);
      if(substr($fid,0,1)==="\x00") break;
      $fs=($ver==3)?be32(substr($data,$pos+4,4)):synchsafe(substr($data,$pos+4,4));
      if($fs<=0) break;
      $frames[]=array($fid,$pos+10,$fs); $pos=$pos+10+$fs;
    }
  } else {
    while($pos+6<=$end){
      $fid=substr($data,$pos,3);
      if(substr($fid,0,1)==="\x00") break;
      $fs=(ord($data[$pos+3])<<16)|(ord($data[$pos+4])<<8)|ord($data[$pos+5]);
      if($fs<=0) break;
      $frames[]=array($fid,$pos+6,$fs); $pos=$pos+6+$fs;
    }
  }
  foreach($frames as $f){
    $id=$f[0]; $fp=$f[1]; $fs=$f[2]; $blk=substr($data,$fp,$fs);
    if($id==='TIT2'||$id==='TT2') $r['title']=id3Decode($blk);
    elseif($id==='TPE1'||$id==='TP1') $r['artist']=id3Decode($blk);
    elseif($id==='TALB'||$id==='TAL') $r['album']=id3Decode($blk);
    elseif($id==='APIC'||$id==='PIC'){
      if(strlen($blk)<2) continue;
      $enc=ord($blk[0]); $i=1;
      if($id==='APIC'){
        $j=strpos($blk,"\x00",$i); if($j===false) continue;
        $mime=substr($blk,$i,$j-$i); $i=$j+1;
        if($mime==='') $mime='image/jpeg';
      } else {
        $fmt=substr($blk,$i,3); $i+=3;
        $mime=($fmt==='png')?'image/png':'image/jpeg';
      }
      $i+=1;
      if($enc==1||$enc==2){ $k=strpos($blk,"\x00\x00",$i); if($k===false) continue; $i=$k+2; }
      else { $k=strpos($blk,"\x00",$i); if($k===false) continue; $i=$k+1; }
      $r['cover']=substr($blk,$i); $r['mime']=$mime;
    }
  }
  return array($r,$end);
}
function parseId3v1($data){
  if(strlen($data)<128) return array(null,null,null);
  $tail=substr($data,-128);
  if(substr($tail,0,3)!=='TAG') return array(null,null,null);
  $t=trim(explode("\x00",substr($tail,3,30))[0]);
  $a=trim(explode("\x00",substr($tail,33,30))[0]);
  $al=trim(explode("\x00",substr($tail,63,30))[0]);
  return array($t,$a,$al);
}
function parseFlac($data){
  $r=array('title'=>null,'artist'=>null,'album'=>null,'cover'=>null,'mime'=>'image/jpeg');
  $pos=4; $n=strlen($data);
  while($pos+4<=$n){
    $hdr=ord($data[$pos]); $last=$hdr&0x80; $btype=$hdr&0x7f;
    $blen=(ord($data[$pos+1])<<16)|(ord($data[$pos+2])<<8)|ord($data[$pos+3]);
    $pos+=4; if($pos+$blen>$n) break; $blk=substr($data,$pos,$blen);
    if($btype==4){
      $q=0; $vlen=le32(substr($blk,$q,4)); $q+=4+$vlen;
      $cnt=le32(substr($blk,$q,4)); $q+=4;
      for($i=0;$i<$cnt && $q+4<=strlen($blk);$i++){
        $clen=le32(substr($blk,$q,4)); $q+=4;
        $kv=substr($blk,$q,$clen); $q+=$clen;
        $eq=strpos($kv,'='); if($eq===false) continue;
        $k=strtoupper(substr($kv,0,$eq)); $v=substr($kv,$eq+1);
        if($k==='TITLE')$r['title']=$v; elseif($k==='ARTIST')$r['artist']=$v; elseif($k==='ALBUM')$r['album']=$v;
      }
    } elseif($btype==6){
      $q=4; $mlen=be32(substr($blk,$q,4)); $q+=4; $mime=substr($blk,$q,$mlen); $q+=$mlen;
      $dlen=be32(substr($blk,$q,4)); $q+=4; $q+=$dlen; $q+=16;
      $imglen=be32(substr($blk,$q,4)); $q+=4;
      $r['cover']=substr($blk,$q,$imglen); $r['mime']=($mime!=='')?$mime:'image/jpeg';
    }
    $pos+=$blen; if($last) break;
  }
  return $r;
}
function mp4Find($d,$key,$start,$end){
  $i=$start;
  while($i+8<=$end){
    $sz=be32(substr($d,$i,4)); $typ=substr($d,$i+4,4);
    if($sz<8||$i+$sz>$end) break;
    if($typ===$key) return array($i,$sz);
    if($typ==='moov'||$typ==='udta'||$typ==='ilst') $sub=mp4Find($d,$key,$i+8,$i+$sz);
    elseif($typ==='meta') $sub=mp4Find($d,$key,$i+12,$i+$sz);
    else $sub=null;
    if($sub) return $sub;
    $i+=$sz;
  }
  return null;
}
function parseMp4($data){
  $r=array('title'=>null,'artist'=>null,'album'=>null,'cover'=>null,'mime'=>'image/jpeg');
  $map=array("\xa9nam"=>"title","\xa9ART"=>"artist","\xa9alb"=>"album");
  foreach($map as $k=>$f){
    $res=mp4Find($data,$k,0,strlen($data));
    if($res){ $off=$res[0]; $sz=$res[1]; $body=substr($data,$off+8,$sz-8);
      if(strlen($body)>=12 && substr($body,4,4)==='data') $val=substr($body,16); else $val=$body;
      $r[$f]=$val; }
  }
  $res=mp4Find($data,'covr',0,strlen($data));
  if($res){ $off=$res[0]; $sz=$res[1]; $body=substr($data,$off+8,$sz-8);
    $flags=0; if(strlen($body)>=12 && substr($body,4,4)==='data'){$flags=be32(substr($body,8,4));$val=substr($body,16);}else $val=$body;
    $r['cover']=$val; $r['mime']=($flags==14)?'image/png':'image/jpeg'; }
  return $r;
}
function audioMeta($p){
  $r=array('title'=>null,'artist'=>null,'album'=>null,'cover'=>null,'mime'=>'image/jpeg');
  if(!is_file($p)) return $r;
  $ext=strtolower(pathinfo($p,PATHINFO_EXTENSION));
  $head=@file_get_contents($p,false,null,0,10);
  $hasId3=($head!==false && substr($head,0,3)==='ID3');
  if($hasId3){
    $size=synchsafe(substr($head,6,4)); $need=10+$size; if($need>4000000)$need=4000000;
    $tag=@file_get_contents($p,false,null,0,$need);
    if($tag!==false){ $pr=parseId3v2($tag); $r=$pr[0]; }
  }
  if($ext==='flac'){
    $sz=filesize($p); $cap=$sz>8000000?8000000:$sz; $d=@file_get_contents($p,false,null,0,$cap);
    if($d!==false){ $rf=parseFlac($d); foreach(array('title','artist','album','cover','mime') as $k){ if($r[$k]===null && isset($rf[$k])) $r[$k]=$rf[$k]; } }
  }
  if($ext==='m4a'||$ext==='mp4'||$ext==='m4b'){
    $sz=filesize($p); $cap=$sz>8000000?8000000:$sz; $d=@file_get_contents($p,false,null,0,$cap);
    if($d!==false){ $rm=parseMp4($d); foreach(array('title','artist','album','cover','mime') as $k){ if($rm[$k]!==null) $r[$k]=$rm[$k]; } }
  }
  if(($r['title']===null||$r['title']==='') && !$hasId3){
    $sz=filesize($p); $cap=$sz>2000000?2000000:$sz; $d=@file_get_contents($p,false,null,0,$cap);
    if($d!==false){ list($t,$a,$al)=parseId3v1($d); if($t!=='')$r['title']=$t; if($a!=='')$r['artist']=$a; if($al!=='')$r['album']=$al; }
  }
  foreach(array('title','artist','album') as $k){ if(empty($r[$k]))$r[$k]=null; }
  return $r;
}
if (isset($_GET['raw'])) {
    $p = $_GET['raw'];
    if (!is_file($p)) { http_response_code(404); exit('not found'); }
    $e = strtolower(pathinfo($p, PATHINFO_EXTENSION));
    if ($e === 'html' || $e === 'htm') { header('Content-Type: text/html; charset=utf-8'); readfile($p); exit; }
    $m = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','bmp'=>'image/bmp','svg'=>'image/svg+xml','ico'=>'image/x-icon','heic'=>'image/heic','heif'=>'image/heif','tif'=>'image/tiff','tiff'=>'image/tiff','avif'=>'image/avif',
    'mp3'=>'audio/mpeg','wav'=>'audio/wav','ogg'=>'audio/ogg','oga'=>'audio/ogg','m4a'=>'audio/mp4','flac'=>'audio/flac','aac'=>'audio/aac','ape'=>'audio/x-ape','wma'=>'audio/x-ms-wma','aiff'=>'audio/aiff','opus'=>'audio/opus','mid'=>'audio/midi','midi'=>'audio/midi',
    'mp4'=>'video/mp4','webm'=>'video/webm','mkv'=>'video/x-matroska','mov'=>'video/quicktime','avi'=>'video/x-msvideo','3gp'=>'video/3gpp','flv'=>'video/x-flv','wmv'=>'video/x-ms-wmv',
    'pdf'=>'application/pdf','epub'=>'application/epub+zip','doc'=>'application/msword','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','xls'=>'application/vnd.ms-excel','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','ppt'=>'application/vnd.ms-powerpoint','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'txt'=>'text/plain; charset=utf-8','md'=>'text/plain; charset=utf-8','json'=>'application/json; charset=utf-8','csv'=>'text/plain; charset=utf-8','css'=>'text/plain; charset=utf-8','js'=>'text/plain; charset=utf-8','php'=>'text/plain; charset=utf-8','xml'=>'text/plain; charset=utf-8','log'=>'text/plain; charset=utf-8','ini'=>'text/plain; charset=utf-8','conf'=>'text/plain; charset=utf-8','yaml'=>'text/plain; charset=utf-8','yml'=>'text/plain; charset=utf-8','py'=>'text/plain; charset=utf-8','java'=>'text/plain; charset=utf-8','c'=>'text/plain; charset=utf-8','h'=>'text/plain; charset=utf-8','cpp'=>'text/plain; charset=utf-8','go'=>'text/plain; charset=utf-8','rs'=>'text/plain; charset=utf-8','sh'=>'text/plain; charset=utf-8','bat'=>'text/plain; charset=utf-8','lua'=>'text/plain; charset=utf-8','sql'=>'text/plain; charset=utf-8','properties'=>'text/plain; charset=utf-8','ts'=>'text/plain; charset=utf-8',
    'ttf'=>'font/ttf','otf'=>'font/otf','woff'=>'font/woff','woff2'=>'font/woff2','zip'=>'application/zip'];
    header('Content-Type: '.(isset($m[$e])?$m[$e]:'application/octet-stream'));
    header('Accept-Ranges: bytes');
    header('Content-Length: '.filesize($p));
    readfile($p);
    exit;
}
if (isset($_GET['meta'])) {
    $p = $_GET['meta'];
    if (!is_file($p)) jsonOut(array('ok'=>false,'error'=>'文件不存在'));
    $t = audioMeta($p);
    jsonOut(array('ok'=>true,'title'=>$t['title'],'artist'=>$t['artist'],'album'=>$t['album'],'hasCover'=>$t['cover']!==null));
}
if (isset($_GET['cover'])) {
    $p = $_GET['cover'];
    if (!is_file($p)) { http_response_code(404); exit('not found'); }
    $t = audioMeta($p);
    if ($t['cover']===null) { http_response_code(404); exit('no cover'); }
    header('Content-Type: '.$t['mime']);
    header('Content-Length: '.strlen($t['cover']));
    echo $t['cover'];
    exit;
}
if (isset($_GET['file'])) {
    $p = $_GET['file'];
    if (!is_file($p)) jsonOut(array('ok'=>false,'error'=>'文件不存在'));
    $e = strtolower(pathinfo($p, PATHINFO_EXTENSION));
    $img = array('jpg','jpeg','png','gif','webp','bmp','svg','ico','heic','heif','tif','tiff','avif');
    $aud = array('mp3','wav','ogg','oga','m4a','flac','aac','ape','wma','aiff','opus','mid','midi');
    $vid = array('mp4','webm','mkv','mov','avi','3gp','flv','wmv','ts');
    $txt = array('txt','md','json','csv','css','js','php','xml','log','ini','conf','yaml','yml','py','java','c','h','cpp','go','rs','sh','bat','lua','sql','properties','env','ts');
    $font = array('ttf','otf','woff','woff2');
    $type = 'other';
    if (in_array($e,$img)) $type='image';
    elseif (in_array($e,$aud)) $type='audio';
    elseif (in_array($e,$vid)) $type='video';
    elseif ($e==='pdf') $type='pdf';
    elseif ($e==='html'||$e==='htm') $type='html';
    elseif ($e==='epub') $type='epub';
    elseif (in_array($e,$font)) $type='font';
    elseif ($e==='zip') $type='zip';
    elseif (in_array($e,$txt)) $type='text';
    jsonOut(array('ok'=>true,'type'=>$type,'ext'=>$e));
}
if (isset($_GET['stat'])) {
    $p = $_GET['stat'];
    $total = @disk_total_space($p);
    $free = @disk_free_space($p);
    if ($total === false || $free === false || $total <= 0) jsonOut(array('ok'=>false,'error'=>'无法获取存储信息'));
    jsonOut(array('ok'=>true,'total'=>$total,'free'=>$free,'used'=>$total-$free));
}
$p = isset($_GET['path']) ? $_GET['path'] : $base;
if (!is_dir($p)) jsonOut(array('ok'=>false,'error'=>'目录不存在或不可访问：'.$p));
if (!is_readable($p)) jsonOut(array('ok'=>false,'error'=>'无权限读取：'.$p));
$items = @scandir($p);
if ($items === false) jsonOut(array('ok'=>false,'error'=>'scandir失败'));
$out = array();
$parent = dirname($p);
if ($p !== '/' && substr($p, -1) === '/') { $p = substr($p, 0, -1); $parent = dirname($p); }
foreach ($items as $n) {
    if ($n === '.' || $n === '..') continue;
    $full = $p . DIRECTORY_SEPARATOR . $n;
    $d = is_dir($full);
    $s = 0; $mt = @filemtime($full); if ($mt === false) $mt = 0;
    if (!$d) { $s = @filesize($full); if ($s === false) $s = 0; }
    $out[] = array('name'=>$n,'path'=>$full,'dir'=>$d,'size'=>$s,'mtime'=>$mt);
}
usort($out, function($a,$b){ if($a['dir']!==$b['dir']) return $a['dir']?-1:1; return strcasecmp($a['name'],$b['name']); });
jsonOut(array('ok'=>true,'path'=>$p,'parent'=>$parent,'items'=>$out));
