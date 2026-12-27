<?php
declare(strict_types=1);
namespace App\Core;

/** Only public HTTPS service endpoints by default. Trusted deployment config may explicitly allow private host:port. */
final class ServiceUrl
{
    public static function options(string $url): array
    {
        $p=parse_url($url);
        if (!is_array($p)||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||!isset($p['host'],$p['scheme'])||preg_match('/[\x00-\x20\\\\]/',$url)) throw new \DomainException('Invalid service URL');
        $host=strtolower(trim($p['host'],'[]'));$scheme=strtolower($p['scheme']);$port=(int)($p['port']??($scheme==='https'?443:80));
        if (!in_array($scheme,['http','https'],true)||$port<1||$port>65535) throw new \DomainException('Invalid service URL');
        $trusted=in_array($host.':'.$port,(array)Config::get('security.private_service_hosts',[]),true);
        if (!$trusted && $scheme!=='https') throw new \DomainException('Service URL must use HTTPS');
        if (filter_var($host,FILTER_VALIDATE_IP)) $ips=[$host];
        elseif (preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D',$host)) {
            $records=@dns_get_record($host,DNS_A|DNS_AAAA)?:[];
            $ips=[];foreach($records as $r) if(isset($r['ip'])||isset($r['ipv6'])) $ips[]=$r['ip']??$r['ipv6'];
        } else throw new \DomainException('Invalid service host');
        if (!$ips) throw new \DomainException('Service DNS resolution failed');
        foreach($ips as $ip) if (!$trusted && !filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)) throw new \DomainException('Private/reserved service address denied');
        $ip=$ips[0];
        // Freeze checked DNS result, prevent redirect or environment proxy bypass.
        return [CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_RESOLVE=>[$host.':'.$port.':'.(str_contains($ip,':')?'['.$ip.']':$ip)]];
    }
}
