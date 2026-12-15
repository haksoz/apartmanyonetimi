<?php
require __DIR__.'/contract-test-bootstrap.php';
if (getenv('DB_CONNECTION') !== 'mysql') throw new RuntimeException('Isolated MySQL required');
$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$script,$userId,$apartmentId,$barrier]=$argv;
if(realpath(dirname($barrier))!==realpath(storage_path('framework/testing')))throw new RuntimeException('Invalid barrier');
touch($barrier.'.ready.'.getmypid());$deadline=microtime(true)+30;
while(!file_exists($barrier)){if(microtime(true)>$deadline)throw new RuntimeException('Barrier timeout');usleep(20000);}
try{app(\App\Support\ApartmentPlus::class)->startTrial(\App\Models\User::findOrFail($userId),\App\Models\Apartment::findOrFail($apartmentId));echo 'accepted';}
catch(\Illuminate\Validation\ValidationException $e){echo 'rejected';}
