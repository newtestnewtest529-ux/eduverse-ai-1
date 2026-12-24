<?php
namespace App\Services;
use DomainException;
final class SharedHosting
{
 public static function limited(): bool {return (string)LearningCompanion::setting('EDUVERSE_HOSTING_PROFILE','full')==='infinityfree_test';}
 public static function requireFeature(string $feature): void {if(self::limited())throw new DomainException(ucfirst($feature).' is disabled in this temporary shared-hosting test. Use CSV, Excel, images or text where available.',503);}
}
