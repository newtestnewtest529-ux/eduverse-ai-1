<?php
namespace App\Filters;
use App\Services\SharedHosting;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\{RequestInterface,ResponseInterface};
final class SharedHostingFilter implements FilterInterface
{
 public function before(RequestInterface $request,$arguments=null)
 {
  if(!SharedHosting::limited())return null;
  $format=$request->getGet('format');$path=$request->getUri()->getPath();
  $blocked=is_string($format)&&strtolower($format)==='pdf'||preg_match('#/fees/payments/[0-9]+/receipt$#',$path);
  $files=method_exists($request,'getFiles')?$request->getFiles():[];
  $visit=function(array $items)use(&$visit):bool{foreach($items as $file){if(is_array($file)){if($visit($file))return true;}elseif($file->isValid()&&($file->getMimeType()==='application/pdf'||str_starts_with($file->getMimeType(),'video/')))return true;}return false;};
  if($blocked||$visit($files))return service('response')->setStatusCode(503)->setHeader('Cache-Control','no-store')->setJSON(['error'=>['code'=>'hosting_feature_unavailable','message'=>'PDF and server-side video processing are disabled in this temporary hosting test. Use CSV, Excel, images or text instead.']]);
  return null;
 }
 public function after(RequestInterface $request,ResponseInterface $response,$arguments=null)
 {
  if(!SharedHosting::limited())return;
  $response->setHeader('X-EduVerse-Hosting-Profile','infinityfree_test');
  if(str_contains($response->getHeaderLine('Content-Type'),'text/html'))$response->setBody(str_ireplace('</body>','<script src="/shared-hosting.js" defer></script></body>',$response->getBody()));
 }
}
