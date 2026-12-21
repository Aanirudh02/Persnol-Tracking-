<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The places that were written into the map search: [name, latitude, longitude, also find by].
     */
    private const PLACES = [
        ['Dr. N.G.P. Arts and Science College, Kalapatti Road, Coimbatore, Tamil Nadu 641048', 11.05580, 77.03750, 'ngp, n.g.p'],
        ['Dr. N.G.P. Institute of Technology, Kalapatti Road, Coimbatore, Tamil Nadu 641048', 11.05700, 77.03600, 'ngp, n.g.p'],
        ['Dr. N.G.P. Research Center / Conference Center, Kalapatti Road, Coimbatore 641048', 11.05650, 77.03700, 'ngp, n.g.p'],
        ['Kalapatti, Coimbatore, Tamil Nadu 641048', 11.07180, 77.03540, 'kalapat'],
        ['Kalapatti Main Road, Civil Aerodrome Post, Coimbatore 641014', 11.04500, 77.03100, 'kalapat'],
        ['Kalapatti Four Roads / Junction, Coimbatore, Tamil Nadu 641048', 11.07450, 77.03700, 'kalapat'],
        ['Mahil Pharmacy & Medicals, Kalapatti Main Road, Nehru Nagar, Coimbatore 641014', 11.04250, 77.03200, 'mahil'],
        ['Mahil Clinic & Pharmacy, SITRA to Kalapatti Road, Coimbatore 641014', 11.03850, 77.03450, 'mahil'],
        ['Nehru Nagar West, Kalapatti Road, Coimbatore, Tamil Nadu 641014', 11.04400, 77.02700, 'nehru, 641014'],
        ['Nehru Nagar East, Kalapatti Main Road, Coimbatore, Tamil Nadu 641014', 11.04350, 77.03150, 'nehru, 641014'],
        ['414-A Tex Park Road, Nehru Nagar West, Coimbatore, Tamil Nadu 641014', 11.01855, 77.02685, 'nehru, 641014, texpark'],
        ['IMIK Technologies, Nehru Nagar, Coimbatore, Tamil Nadu 641014', 11.01855, 77.02685, 'nehru, 641014'],
        ['112 Goldwins, Civil Aerodrome Post, Chinniyampalayam, Coimbatore, Tamil Nadu 641062', 11.03085, 77.04295, 'goldwin, chinniyampalayam, chinniampalayam'],
        ['Chinniyampalayam, Avinashi Road, Coimbatore, Tamil Nadu 641062', 11.03250, 77.05100, 'goldwin, chinniyampalayam, chinniampalayam'],
        ['DMart Chinniyampalayam, Avinashi Road, Coimbatore 641062', 11.03400, 77.04900, 'goldwin, chinniyampalayam, chinniampalayam, d mart'],
        ['SITRA Junction, Avinashi Road, Civil Aerodrome Post, Coimbatore 641014', 11.03450, 77.03900, 'sitra, airport'],
        ['Coimbatore International Airport (CJB), Peelamedu, Coimbatore 641014', 11.02980, 77.04340, 'sitra, airport'],
        ['Kovai Medical Center and Hospital (KMCH), Avinashi Road, Coimbatore 641014', 11.03350, 77.03200, 'kmch, kovai medical'],
        ['Hope College, Avinashi Road, Peelamedu, Coimbatore 641004', 11.02550, 77.00550, 'hope college, hopecollege'],
        ['Gandhipuram Central Bus Stand, Coimbatore, Tamil Nadu 641012', 11.01800, 76.96700, 'gandhipuram'],
        ['Peelamedu, Coimbatore, Tamil Nadu 641004', 11.02700, 77.01500, 'peelamedu'],
    ];

    /**
     * A new table only, and each person who is there now gets these places. No other row is touched.
     */
    public function up(): void
    {
        Schema::create('saved_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('keywords')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (DB::table('users')->pluck('id') as $userId) {
            DB::table('saved_places')->insert(array_map(fn (array $place): array => [
                'user_id' => $userId, 'name' => $place[0], 'latitude' => $place[1], 'longitude' => $place[2], 'keywords' => $place[3],
                'created_at' => $now, 'updated_at' => $now,
            ], self::PLACES));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_places');
    }
};
