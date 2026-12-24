<?php
namespace App\Controllers;
use App\Services\PublicDiscovery;
use CodeIgniter\HTTP\ResponseInterface;

final class LandingController extends BaseController
{
    public function index(): ResponseInterface
    {
        $discovery = PublicDiscovery::context();
        $faqs = PublicDiscovery::faqs();
        $productTour=null;try{$productTour=\App\Services\Inspiration::publicTour();}catch(\Throwable $error){log_message('error','Optional product tour unavailable: {kind}',['kind'=>get_class($error)]);}
        // The bundled public sample walkthrough is approved site content; editorial tours can replace it.
        if (!$productTour) {
            $productTour = ['id'=>'sample', 'title'=>'Watch the platform tour',
                'body'=>'See attendance, lessons, fees and family access in a narrated tour in under two minutes. All records shown are fictional samples.',
                'has_video'=>true, 'language'=>'en', 'duration_seconds'=>115, 'starts_at'=>'2026-11-29T00:00:00Z',
                'video_url'=>'/product-media/walkthrough.mp4', 'captions_url'=>'/product-media/walkthrough.vtt',
                'transcript'=>file_get_contents(FCPATH . 'product-media/transcript.txt')];
            $productTour['variants'] = [];
            foreach (['en'=>'English', 'hi'=>'हिन्दी', 'mr'=>'मराठी'] as $language=>$label) {
                $suffix = $language === 'en' ? '' : '-' . $language;
                $productTour['variants'][$language] = ['label'=>$label, 'video'=>'/product-media/walkthrough'.$suffix.'.mp4'.($language==='mr'?'?v=marathi-2':''), 'captions'=>'/product-media/walkthrough'.$suffix.'.vtt'.($language==='mr'?'?v=marathi-2':''), 'transcript'=>file_get_contents(FCPATH.'product-media/transcript'.$suffix.'.txt')];
            }
        }
        return $this->response->setHeader('X-Robots-Tag', $discovery['robots'])
            ->setContentType('text/html')->setBody(view('landing', ['discovery' => $discovery, 'productFaqs' => $faqs,
                'discoveryGraph' => PublicDiscovery::graph($discovery, $faqs, $productTour),'productTour'=>$productTour]));
    }

    public function robots(): ResponseInterface
    {
        $context = PublicDiscovery::context();
        $rules = "User-agent: *\n";
        if (!$context['indexable']) {
            $rules .= "Disallow: /\n";
        } else {
            $rules .= "Allow: /\n";
            foreach (['api', 'portal', 'dashboard', 'sign-in', 'register', 'recover-account', 'accept-invitation', 'reset-password', 'admissions', 'enquire', 'calendar', 'demo'] as $private) {
                $rules .= 'Disallow: /' . $private . "\n";
            }
            $rules .= 'Sitemap: ' . $context['canonical'] . "sitemap.xml\n";
        }
        return $this->response->setContentType('text/plain')->setHeader('Cache-Control', 'no-cache')->setBody($rules);
    }

    public function sitemap(): ResponseInterface
    {
        $context = PublicDiscovery::context();
        $location = htmlspecialchars($context['canonical'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $entry = $context['indexable'] ? '<url><loc>' . $location . '</loc></url>' : '';
        return $this->response->setContentType('application/xml')->setHeader('X-Robots-Tag', 'noindex')
            ->setHeader('Cache-Control', 'no-cache')->setBody('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $entry . '</urlset>');
    }
}
