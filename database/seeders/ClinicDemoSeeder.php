<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\DayOfWeek;
use App\Enums\Gender;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use App\Models\MedicalRecord;
use App\Models\Specialty;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ClinicDemoSeeder extends Seeder
{
    // Seed specialties, admin, receptionist, 2 doctors with schedules, and 3 patients (1 restricted).
    public function run(): void {
        // 1. Seed the 5 Dental Specialties
        $specialtiesData = [
            ['name' => 'Orthodontics', 'description' => 'Alignment of teeth and jaws using braces and clear aligners.'],
            ['name' => 'Oral & Maxillofacial Surgery', 'description' => 'Surgical extractions, wisdom teeth, and jaw procedures.'],
            ['name' => 'Dental Implants', 'description' => 'Permanent titanium tooth root replacements and prosthetics.'],
            ['name' => 'Endodontics', 'description' => 'Root canal therapy and dental pulp treatments.'],
            ['name' => 'Cosmetic Dentistry', 'description' => 'Veneers, teeth whitening, and aesthetic smile design.'],
        ];

        $specialties = [];
        foreach ($specialtiesData as $item) {
            $specialties[$item['name']] = Specialty::firstOrCreate(
                ['name' => $item['name']],
                ['description' => $item['description']]
            );
        }

        // 2. Seed Super Admin User
        $admin = User::firstOrCreate(
            ['email' => 'admin@clinic.com'],
            [
                'first_name' => 'System',
                'last_name' => 'Admin',
                'phone' => '0900000001',
                'age' => 35,
                'gender' => Gender::MALE,
                'password' => Hash::make('Password123!'),
            ]
        );
        $admin->syncRoles(['admin']);

        // 3. Seed Receptionist User
        $receptionist = User::firstOrCreate(
            ['email' => 'receptionist@clinic.com'],
            [
                'first_name' => 'Lina',
                'last_name' => 'Hassan',
                'phone' => '0900000002',
                'age' => 28,
                'gender' => Gender::FEMALE,
                'password' => Hash::make('Password123!'),
            ]
        );
        $receptionist->syncRoles(['receptionist']);

        // 4. Seed Doctor 1 (30-min slots | Orthodontics & Cosmetic Dentistry | Sun, Tue, Thu 09:00-15:00)
        $doctor1 = User::firstOrCreate(
            ['email' => 'dr.ahmad@clinic.com'],
            [
                'first_name' => 'Ahmad',
                'last_name' => 'Mansour',
                'phone' => '0900000003',
                'age' => 40,
                'gender' => Gender::MALE,
                'password' => Hash::make('Password123!'),
            ]
        );
        $doctor1->syncRoles(['doctor']);

        DoctorProfile::updateOrCreate(
            ['user_id' => $doctor1->id],
            [
                'slot_duration_minutes' => 30,
                'bio' => 'Senior Orthodontist and Cosmetic Dentistry Specialist with 12 years of experience.',
            ]
        );

        $doctor1->specialties()->sync([
            $specialties['Orthodontics']->id,
            $specialties['Cosmetic Dentistry']->id,
        ]);

        foreach ([DayOfWeek::SUNDAY, DayOfWeek::TUESDAY, DayOfWeek::THURSDAY] as $day) {
            DoctorSchedule::updateOrCreate(
                ['doctor_id' => $doctor1->id, 'day_of_week' => $day->value],
                ['start_time' => '09:00:00', 'end_time' => '15:00:00', 'is_active' => true]
            );
        }

        // 5. Seed Doctor 2 (45-min slots | Surgery, Implants & Endodontics | Mon, Wed 10:00-16:00)
        $doctor2 = User::firstOrCreate(
            ['email' => 'dr.sara@clinic.com'],
            [
                'first_name' => 'Sara',
                'last_name' => 'Khoury',
                'phone' => '0900000004',
                'age' => 37,
                'gender' => Gender::FEMALE,
                'password' => Hash::make('Password123!'),
            ]
        );
        $doctor2->syncRoles(['doctor']);

        DoctorProfile::updateOrCreate(
            ['user_id' => $doctor2->id],
            [
                'slot_duration_minutes' => 45,
                'bio' => 'Oral Surgeon and Implantology Consultant.',
            ]
        );

        $doctor2->specialties()->sync([
            $specialties['Oral & Maxillofacial Surgery']->id,
            $specialties['Dental Implants']->id,
            $specialties['Endodontics']->id,
        ]);

        foreach ([DayOfWeek::MONDAY, DayOfWeek::WEDNESDAY] as $day) {
            DoctorSchedule::updateOrCreate(
                ['doctor_id' => $doctor2->id, 'day_of_week' => $day->value],
                ['start_time' => '10:00:00', 'end_time' => '16:00:00', 'is_active' => true]
            );
        }

        // 6. Seed 3 Patients (2 active, 1 restricted due to 2 no-shows within 60 days)
        $patient1 = User::firstOrCreate(
            ['email' => 'patient1@clinic.com'],
            [
                'first_name' => 'Omar',
                'last_name' => 'Al-Ali',
                'phone' => '0900000005',
                'age' => 26,
                'gender' => Gender::MALE,
                'password' => Hash::make('Password123!'),
            ]
        );
        $patient1->syncRoles(['patient']);

        $patient2 = User::firstOrCreate(
            ['email' => 'patient2@clinic.com'],
            [
                'first_name' => 'Maya',
                'last_name' => 'Darwish',
                'phone' => '0900000006',
                'age' => 31,
                'gender' => Gender::FEMALE,
                'password' => Hash::make('Password123!'),
            ]
        );
        $patient2->syncRoles(['patient']);

        $restrictedPatient = User::firstOrCreate(
            ['email' => 'restricted@clinic.com'],
            [
                'first_name' => 'Khaled',
                'last_name' => 'Nasser',
                'phone' => '0900000007',
                'age' => 29,
                'gender' => Gender::MALE,
                'password' => Hash::make('Password123!'),
                'restricted_until' => Carbon::now()->addDays(14),
            ]
        );
        $restrictedPatient->syncRoles(['patient']);

        // 7. Seed Sample Appointments & Medical Record for Immediate Testing
        $pastSunday = Carbon::now()->previous(Carbon::SUNDAY)->toDateString();
        $nextTuesday = Carbon::now()->next(Carbon::TUESDAY)->toDateString();
        $nextWednesday = Carbon::now()->next(Carbon::WEDNESDAY)->toDateString();

        // Completed past appointment with Medical Record for Patient 1
        $completedAppointment = Appointment::firstOrCreate(
            [
                'patient_id' => $patient1->id,
                'doctor_id' => $doctor1->id,
                'appointment_date' => $pastSunday,
                'start_time' => '10:00:00',
            ],
            [
                'specialty_id' => $specialties['Orthodontics']->id,
                'booked_by' => $patient1->id,
                'end_time' => '10:30:00',
                'status' => AppointmentStatus::COMPLETED,
                'arrived_at' => Carbon::parse("{$pastSunday} 09:50:00"),
                'completed_at' => Carbon::parse("{$pastSunday} 10:28:00"),
            ]
        );

        MedicalRecord::firstOrCreate(
            ['appointment_id' => $completedAppointment->id],
            [
                'doctor_id' => $doctor1->id,
                'diagnosis' => 'Mild upper anterior crowding.',
                'prescription' => 'Chlorhexidine 0.12% mouthwash twice daily for 7 days.',
                'procedures' => 'Dental impressions, panoramic X-ray review, and orthodontic bracket placement.',
                'notes' => 'Follow-up adjustment scheduled in 4 weeks.',
            ]
        );

        // Upcoming confirmed appointment for Patient 1
        Appointment::firstOrCreate(
            [
                'patient_id' => $patient1->id,
                'doctor_id' => $doctor1->id,
                'appointment_date' => $nextTuesday,
                'start_time' => '11:00:00',
            ],
            [
                'specialty_id' => $specialties['Orthodontics']->id,
                'booked_by' => $patient1->id,
                'end_time' => '11:30:00',
                'status' => AppointmentStatus::CONFIRMED,
            ]
        );

        // Upcoming confirmed appointment for Patient 2
        Appointment::firstOrCreate(
            [
                'patient_id' => $patient2->id,
                'doctor_id' => $doctor2->id,
                'appointment_date' => $nextWednesday,
                'start_time' => '10:00:00',
            ],
            [
                'specialty_id' => $specialties['Dental Implants']->id,
                'booked_by' => $receptionist->id,
                'end_time' => '10:45:00',
                'status' => AppointmentStatus::CONFIRMED,
            ]
        );

        // Two historical no-shows within the last 60 days justifying Restricted Patient's ban
        $noShowDate1 = Carbon::now()->subDays(20)->previous(Carbon::SUNDAY)->toDateString();
        $noShowDate2 = Carbon::now()->subDays(5)->previous(Carbon::TUESDAY)->toDateString();

        Appointment::firstOrCreate(
            [
                'patient_id' => $restrictedPatient->id,
                'doctor_id' => $doctor1->id,
                'appointment_date' => $noShowDate1,
                'start_time' => '12:00:00',
            ],
            [
                'specialty_id' => $specialties['Cosmetic Dentistry']->id,
                'booked_by' => $restrictedPatient->id,
                'end_time' => '12:30:00',
                'status' => AppointmentStatus::NO_SHOW,
            ]
        );

        Appointment::firstOrCreate(
            [
                'patient_id' => $restrictedPatient->id,
                'doctor_id' => $doctor1->id,
                'appointment_date' => $noShowDate2,
                'start_time' => '13:00:00',
            ],
            [
                'specialty_id' => $specialties['Cosmetic Dentistry']->id,
                'booked_by' => $restrictedPatient->id,
                'end_time' => '13:30:00',
                'status' => AppointmentStatus::NO_SHOW,
            ]
        );
    }
}