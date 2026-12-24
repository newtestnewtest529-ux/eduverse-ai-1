<?php
namespace App\Services;
use DomainException;

final class FormUploadProcessor
{
    public static function process(string $path, string $extension, array $policy): array
    {
        if($extension==='pdf')SharedHosting::requireFeature('PDF upload');
        $types=['png'=>'image/png','jpeg'=>'image/jpeg','webp'=>'image/webp','pdf'=>'application/pdf','txt'=>'text/plain'];
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if(!isset($types[$extension]) || !in_array($extension,$policy['types'],true) || $mime!==$types[$extension]) throw new DomainException('Choose a permitted file with matching contents and extension.',400);
        $scan=self::scan($path,(bool)($policy['requireScan']??false));
        $bytes=file_get_contents($path); $processing='validated-text';
        if(in_array($extension,['png','jpeg','webp'],true)) {
            $size=@getimagesize($path);
            if(!$size || $size[0]>4096 || $size[1]>4096 || $size[0]*$size[1]>8000000) throw new DomainException('Images must fit 4096 pixels per side and 8 megapixels.',400);
            $source=@imagecreatefromstring($bytes);
            if(!$source) throw new DomainException('The image could not be decoded.',400);
            try {
                if($extension==='jpeg') {
                    $orientation=(int)(@exif_read_data($path)['Orientation']??1);
                    if(in_array($orientation,[2,4,5,7],true)) imageflip($source,IMG_FLIP_HORIZONTAL);
                    $angle=match($orientation){3,4=>180,6,7=>-90,5,8=>90,default=>0};
                    if($angle){$rotated=imagerotate($source,$angle,0);imagedestroy($source);$source=$rotated;}
                }
                $ratio=min(1,($policy['imageWidth']??1200)/imagesx($source),($policy['imageHeight']??1200)/imagesy($source));
                $target=imagecreatetruecolor(max(1,(int)round(imagesx($source)*$ratio)),max(1,(int)round(imagesy($source)*$ratio)));
                imagealphablending($target,false);imagesavealpha($target,true);imagefill($target,0,0,imagecolorallocatealpha($target,0,0,0,127));
                imagecopyresampled($target,$source,0,0,0,0,imagesx($target),imagesy($target),imagesx($source),imagesy($source));
                ob_start();imagepng($target,null,8);$bytes=ob_get_clean();imagedestroy($target);
                $mime='image/png';$extension='png';$processing='reencoded-image';
            } finally {imagedestroy($source);}
        } elseif($extension==='pdf') {
            $output=tempnam(sys_get_temp_dir(),'ev_pdf_');
            try {
                $pipes=[];$process=proc_open(['/opt/eduverse-pdf/bin/python',ROOTPATH.'scripts/sanitize-form-pdf.py',$path,$output],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                if(!is_resource($process)) throw new DomainException('PDF processing is unavailable.',503);
                fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$start=microtime(true);$failed=false;
                do {$status=proc_get_status($process);if(!$status['running'])break;if(microtime(true)-$start>15){proc_terminate($process,9);$failed=true;break;}usleep(100000);} while(true);
                fclose($pipes[1]);fclose($pipes[2]);proc_close($process);
                if($failed || ($status['exitcode']??-1)!==0 || !is_file($output) || filesize($output)<1) throw new DomainException('PDF could not be sanitized. Use an unencrypted PDF with at most ten normal-sized pages.',400);
                $bytes=file_get_contents($output);$processing='rasterized-pdf';
            } finally {if(is_file($output))unlink($output);}
        } elseif(!mb_check_encoding($bytes,'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$bytes)) throw new DomainException('Text uploads must be plain UTF-8 text.',400);
        if(strlen($bytes)>($policy['maxMb']??4)*1024*1024) throw new DomainException('Processed file exceeds this field’s size limit.',400);
        return ['contents'=>$bytes,'mime'=>$mime,'extension'=>$extension,'processing'=>$processing.($scan?'+antivirus':'')];
    }
    public static function scan(string $path,bool $required): bool
    {
        $host=(string)env('EDUVERSE_CLAMAV_HOST','');
        if($host===''){if($required)throw new DomainException('This field requires antivirus scanning, but no scanner is configured.',503);return false;}
        $socket=@stream_socket_client('tcp://'.$host.':'.(int)env('EDUVERSE_CLAMAV_PORT',3310),$code,$message,3);
        if(!$socket)throw new DomainException('The upload scanner is unavailable. Try again later.',503);
        stream_set_timeout($socket,15);
        try {
            self::send($socket,"zINSTREAM\0");$file=fopen($path,'rb');
            try {while(!feof($file)){ $chunk=fread($file,8192);self::send($socket,pack('N',strlen($chunk)).$chunk); }}finally{fclose($file);}
            self::send($socket,pack('N',0));$reply=stream_get_line($socket,4096,"\0");
            if(!$reply || !str_ends_with(trim($reply),'OK'))throw new DomainException('The scanner rejected the file or could not verify it.',400);
            return true;
        }finally{fclose($socket);}
    }
    private static function send($socket,string $data): void
    {
        while($data!==''){ $written=fwrite($socket,$data);if(!$written)throw new DomainException('The scanner connection failed.',503);$data=substr($data,$written); }
    }
}
