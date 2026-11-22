<?php

namespace Modules\Projects\database\seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Projects\Models\MeasurementSchedule;
use Modules\Projects\Models\MeasurementTemplateType;

/**
 * Transcribes the real "GOVERNOR'S DOOR SCHEDULE" sample the user supplied
 * into a standalone (no project/customer yet) MeasurementSchedule against
 * the "Door Schedule" template, so it doesn't have to be re-typed by hand -
 * the user will assign it to its project later from the schedule's Edit
 * page (MeasurementScheduleController::update()'s unassigned-subject path).
 *
 * The FRAME column in the source is a stacked cell of a thickness number
 * over a material label (e.g. "290 / METAL FRAME") - split here into the
 * template's separate thickness/frame_material columns. The source's own
 * free-text "Remark" banner (swing + security classification + opening
 * direction jammed together) is decomposed into the template's three
 * structured columns instead, consistent with how the template itself was
 * harmonized (see MeasurementTemplateTypesSeeder).
 *
 * Exterior/Interior Preview photo columns are left blank - the source is a
 * PDF, not individual image files, so there is nothing to attach them from
 * here. Upload the real photos per row from the schedule's Edit page.
 *
 * Idempotent: re-running this does not create a second copy for a company
 * that already has one (checked by company_id + title + version 1).
 */
class GovernorsDoorScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('name', 'Thekan Furniture Limited, Nigeria')->first();
        if (!$company) {
            $this->command?->warn('Skipping Governor\'s Door Schedule seed - company "Thekan Furniture Limited, Nigeria" not found.');

            return;
        }

        $templateType = MeasurementTemplateType::where('company_id', $company->id)->where('name', 'Door Schedule')->first();
        if (!$templateType) {
            $this->command?->warn('Skipping Governor\'s Door Schedule seed - "Door Schedule" template not found for '.$company->name.'.');

            return;
        }

        if (MeasurementSchedule::where('company_id', $company->id)->where('title', "Governor's Door Schedule")->where('version', 1)->exists()) {
            return;
        }

        $admin = User::where('email', 'aymi247@gmail.com')->first();

        $schedule = MeasurementSchedule::create([
            'company_id'       => $company->id,
            'project_id'       => null,
            'customer_id'      => null,
            'template_type_id' => $templateType->id,
            'title'            => "Governor's Door Schedule",
            'version'          => 1,
            'is_latest'        => true,
            'status'           => 'draft',
            'notes'            => $this->notes(),
            'created_by'       => $admin?->id,
            'updated_by'       => $admin?->id,
        ]);

        foreach ($this->rows() as $i => $row) {
            $schedule->rows()->create(['values' => $row, 'sort_order' => $i]);
        }
    }

    private function notes(): string
    {
        return implode("\n", [
            '1. All dimensions are in CENTIMETERS (CM) unless otherwise stated.',
            '2. Verify all opening sizes on site before fabrication or installation.',
            '3. Confirm door handing, swing direction, ironmongery set and fire-rating requirements against the architectural drawings and applicable codes.',
            '4. Do not scale drawings. Report discrepancies to the Architect / Project Consultant before proceeding.',
            '5. Transcribed from the source "GOVERNOR\'S DOOR SCHEDULE" document. Source summary totals: Overall Total No. = 63 (sum of qty column), Exterior Total = 14, Interior Total = 49, Total Non-Security Door = 42, Total Security Door = 21. Exterior/Interior Preview photo columns were left blank here - upload the actual door photos per row from this schedule\'s Edit page.',
        ]);
    }

    private function row($doorMark, $area, $location, $classification, $swing, $opening, $height, $width, $thickness, $frame, $qty, $description = ''): array
    {
        return [
            'door_mark'           => (string) $doorMark,
            'location_room'       => $location,
            'area_section'        => $area,
            'door_type'           => '',
            'door_classification' => $classification,
            'swing_type'          => $swing,
            'opening_direction'   => $opening,
            'width'               => $width,
            'height'              => $height,
            'thickness'           => $thickness,
            'door_leaf_material'  => '',
            'frame_material'      => $frame,
            'finish_colour'       => '',
            'hardware'            => '',
            'fire_rating'         => '',
            'qty'                 => $qty,
            'description'         => $description,
            'exterior_preview'    => null,
            'interior_preview'    => null,
            'remarks'             => '',
            'review'              => '',
        ];
    }

    private function rows(): array
    {
        $bio = 'The finished door should combine high-level residential security, advanced biometric smart-access technology and contemporary luxury aesthetics. NO FACE ID. All digital access features must be discreetly integrated into the gold handles to maintain a clean, elegant and seamless architectural appearance. Both interior and exterior finishing is subjected to the image shown.';
        $bulletOnly = 'The finished door should combine high-level residential security, ONLY BULLET PROOF. Both interior and exterior finishing is subjected to the image shown.';
        $biometricHandle = 'The finished door should combine high-level residential security, with biometric handle. BULLET PROOF. Both interior and exterior finishing is subjected to the image shown.';
        $flush = 'Regular internal flush door finished with high density compress board with fiber profile, fire resistance. Both interior and exterior finish is subjected to the image shown.';

        $SEC = 'Security Door / Bullet Proof';
        $REG = 'Regular Door';
        $SINGLE = 'Single Swing';
        $DOUBLE = 'Double Swing';
        $ONEHALF = 'One and a Half Swing';
        $L = 'Left';
        $R = 'Right';
        $NA = 'N/A';

        $EXT = 'Exterior';
        $FF = 'First Floor Interior';
        $GF = 'Ground Floor Interior';

        return [
            // Exterior
            $this->row(1, $EXT, 'Ground Floor Entrance Door', $SEC, $DOUBLE, $NA, 3040, 1900, 290, 'Metal Frame', 1, $bio),
            $this->row(1, $EXT, 'First Floor Balcony', $SEC, $SINGLE, $R, 3000, 125, 280, 'Metal Frame', 1),
            $this->row(2, $EXT, 'Garage Entrance', $SEC, $SINGLE, $R, 2460, 1200, 360, 'Metal Frame', 1, $bulletOnly),
            $this->row(3, $EXT, 'Terrace - Ground and First Floor', $SEC, $DOUBLE, $NA, 2400, 2000, 280, 'Metal Frame', 4),
            $this->row(4, $EXT, 'Kitchen Lobby', $SEC, $SINGLE, $R, 2400, 1960, 280, 'Metal Frame', 1, $bio),
            $this->row(5, $EXT, 'Entrance to Stairs', $SEC, $SINGLE, $L, 2400, 1040, 300, 'Metal Frame', 1),
            $this->row(6, $EXT, 'Kitchen Veranda', $SEC, $DOUBLE, $NA, 2400, 1960, 280, 'Metal Frame', 1),
            $this->row(7, $EXT, 'Control Room', $SEC, $SINGLE, $L, 2400, 960, 280, 'Metal Frame', 1),
            $this->row(8, $EXT, 'Waiting Area Verandah', $SEC, $SINGLE, $L, 2470, 1050, 210, 'Metal Frame', 1),
            $this->row(9, $EXT, 'Waiting Area Exit', $SEC, $SINGLE, $R, 2400, 1230, 210, 'Metal Frame', 1),
            $this->row(10, $EXT, 'Waiting Area Entrance', $SEC, $DOUBLE, $NA, 2400, 1800, 210, 'Metal Frame', 1),

            // First Floor Interior
            $this->row(1, $FF, 'Walk Way 1', $REG, $DOUBLE, $NA, 2400, 1860, 280, 'Frame', 1, $flush),
            $this->row(2, $FF, "Master's Room", $SEC, $SINGLE, $R, 2400, 1200, 280, 'Frame', 1, $biometricHandle),
            $this->row(3, $FF, "Master's Room Bath", $REG, $SINGLE, $R, 2400, 1030, 280, 'Frame', 1),
            $this->row(4, $FF, "Master's Room Closet", $REG, $SINGLE, $R, 2400, 1050, 280, 'Frame', 1),
            $this->row(5, $FF, "Master's Room Stair Case Up", $SEC, $SINGLE, $R, 2400, 1010, 280, 'Frame', 1, $bulletOnly),
            $this->row(6, $FF, "Master's Room W/C", $REG, $SINGLE, $L, 2400, 1000, 280, 'Frame', 1, $bio),
            $this->row(7, $FF, 'Lobby Entrance (1)', $REG, $DOUBLE, $NA, 2400, 1900, 280, 'Frame', 1),
            $this->row(8, $FF, 'Hallway', $REG, $DOUBLE, $NA, 2400, 1860, 210, 'Frame', 1),
            $this->row(9, $FF, 'Private Sitting', $REG, $SINGLE, $R, 2400, 2000, 280, 'Frame', 1),
            $this->row(10, $FF, 'Lobby to Rooms', $REG, $DOUBLE, $NA, 2400, 1250, 280, 'Frame', 1),
            $this->row(11, $FF, 'Service Room', $REG, $SINGLE, $R, 2400, 1000, 210, 'Frame', 1),
            $this->row(12, $FF, 'Cinema', $REG, $SINGLE, $L, 2400, 1180, 280, 'Frame', 1),
            $this->row(13, $FF, 'Room 4', $REG, $SINGLE, $L, 2400, 1010, 280, 'Frame', 1),
            $this->row(14, $FF, 'Room 4 W/C', $REG, $SINGLE, $L, 2400, 1000, 280, 'Frame', 1),
            $this->row(15, $FF, 'Room 6', $REG, $SINGLE, $R, 2400, 1050, 280, 'Frame', 1),
            $this->row(16, $FF, 'Room 6 W/C', $REG, $SINGLE, $R, 2400, 1000, 210, 'Frame', 1),
            $this->row(17, $FF, 'Room 5', $REG, $SINGLE, $R, 2400, 1000, 280, 'Frame', 1),
            $this->row(18, $FF, 'Room 5 W/C', $REG, $SINGLE, $R, 2400, 1000, 210, 'Frame', 1),
            $this->row(19, $FF, "Madam's Room", $SEC, $SINGLE, $R, 2400, 1300, 280, 'Frame', 1, $biometricHandle),
            $this->row(20, $FF, "Madam's Bath", $REG, $SINGLE, $L, 2400, 1050, 280, 'Frame', 1),

            // Ground Floor Interior
            $this->row(1, $GF, 'Main Sitting Room', $REG, $DOUBLE, $NA, 2400, 1500, 270, 'Frame', 1),
            $this->row(2, $GF, 'Lobby to Main Sitting', $REG, $DOUBLE, $NA, 2400, 2000, 270, 'Frame', 1),
            $this->row(3, $GF, 'Main Sitting Room to Sitting Room 4 Lobby / Arrival to Garage Lobby', $REG, $ONEHALF, $NA, 2400, 1450, 300, 'Frame', 2),
            $this->row(4, $GF, 'Main Sitting Room Store', $REG, $SINGLE, $R, 2400, 980, 270, 'Frame', 1),
            $this->row(5, $GF, 'Main Sitting Room to Lift', $SEC, $SINGLE, $R, 2400, 1100, 270, 'Metal Frame', 1, $bulletOnly),
            $this->row(6, $GF, 'Lobby to Lift', $SEC, $SINGLE, $R, 2400, 900, 210, 'Metal Frame', 1),
            $this->row(7, $GF, 'Main Sitting Room W/C', $REG, $SINGLE, $L, 2400, 900, 210, 'Frame', 1),
            $this->row(8, $GF, 'Kitchen to Wet Store Lobby', $REG, $SINGLE, $R, 2400, 1050, 350, 'Frame', 1),
            $this->row(9, $GF, 'Dry Store', $REG, $SINGLE, $L, 2400, 980, 350, 'Frame', 1),
            $this->row(10, $GF, 'Wet Store', $REG, $SINGLE, $L, 2400, 980, 350, 'Frame', 1),
            $this->row(11, $GF, 'Kitchen / Lobby / Dining / Arrival to Lobby', $REG, $DOUBLE, $NA, 2400, 2000, 350, 'Frame', 6),
            $this->row(12, $GF, 'Kitchen to Dining', $REG, $DOUBLE, $NA, 2400, 1820, 350, 'Frame', 1),
            $this->row(13, $GF, 'Sitting Room 2', $REG, $SINGLE, $L, 2400, 1300, 350, 'Frame', 1),
            $this->row(14, $GF, 'Sitting Room 2 to W/C Lobby', $REG, $SINGLE, $R, 2400, 1200, 350, 'Frame', 1),
            $this->row(15, $GF, 'Sitting Room 2 W/C', $REG, $SINGLE, $R, 2400, 840, 350, 'Frame', 1),
            $this->row(16, $GF, 'Stair Case 1 / Stair Case 2', $SEC, $SINGLE, $R, 2400, 1200, 280, 'Metal Frame', 2, $bulletOnly),
            $this->row(17, $GF, 'Electrical Panel', $REG, $SINGLE, $L, 2400, 1000, 330, 'Frame', 1),
            $this->row(18, $GF, 'Store', $REG, $SINGLE, $L, 2400, 900, 300, 'Frame/No Sub Frame', 1),
            $this->row(19, $GF, 'Sitting Room 4', $REG, $SINGLE, $R, 2400, 1380, 350, 'Frame', 1),
            $this->row(18, $GF, 'Sitting Room 4 W/C', $REG, $SINGLE, $L, 2400, 850, 350, 'Frame', 1),
            $this->row(19, $GF, 'Bedroom 1', $REG, $SINGLE, $L, 2400, 1100, 330, 'Frame', 1),
            $this->row(20, $GF, 'Bedroom 1 W/C', $REG, $SINGLE, $L, 2400, 990, 281, 'Frame', 1),
        ];
    }
}
