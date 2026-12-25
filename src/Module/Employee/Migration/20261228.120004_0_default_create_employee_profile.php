<?php

declare(strict_types=1);

namespace App\Module\Employee\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Employee: образование, сертификаты, воинский учёт, согласия и контакты.
 */
class OrmDefaultCreateEmployeeProfile extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.employee_education (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    level character varying(32) NOT NULL,
                    institution character varying(255) NOT NULL,
                    faculty character varying(255),
                    specialty character varying(255),
                    graduation_year integer NOT NULL,
                    document_number character varying(128),
                    file_attachment_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_education_level_check CHECK (level IN ('secondary','vocational','higher','postgraduate'))
                )
            SQL,
            "CREATE SEQUENCE public.employee_education_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_education_id_seq OWNED BY public.employee_education.id",
            "ALTER TABLE ONLY public.employee_education ALTER COLUMN id SET DEFAULT nextval('public.employee_education_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_education ADD CONSTRAINT employee_education_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_education ADD CONSTRAINT employee_education_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employee_education ADD CONSTRAINT employee_education_fk_attachment FOREIGN KEY (file_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employee_education_index_employee ON public.employee_education USING btree (employee_id)",

            <<<'SQL'
                CREATE TABLE public.employee_certifications (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    issuer character varying(255) NOT NULL,
                    issued_at date NOT NULL,
                    expires_at date,
                    number character varying(128),
                    file_attachment_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            "CREATE SEQUENCE public.employee_certifications_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_certifications_id_seq OWNED BY public.employee_certifications.id",
            "ALTER TABLE ONLY public.employee_certifications ALTER COLUMN id SET DEFAULT nextval('public.employee_certifications_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_certifications ADD CONSTRAINT employee_certifications_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_certifications ADD CONSTRAINT employee_certifications_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employee_certifications ADD CONSTRAINT employee_certifications_fk_attachment FOREIGN KEY (file_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employee_certifications_index_employee ON public.employee_certifications USING btree (employee_id)",
            "CREATE INDEX employee_certifications_index_expires ON public.employee_certifications USING btree (expires_at)",

            <<<'SQL'
                CREATE TABLE public.employee_military (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    rank character varying(255),
                    category character varying(64),
                    vus character varying(64),
                    registration_type character varying(16),
                    commission_date date,
                    unfit_reason text,
                    file_attachment_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_military_registration_check CHECK (registration_type IS NULL OR registration_type IN ('general','special'))
                )
            SQL,
            "CREATE SEQUENCE public.employee_military_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_military_id_seq OWNED BY public.employee_military.id",
            "ALTER TABLE ONLY public.employee_military ALTER COLUMN id SET DEFAULT nextval('public.employee_military_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_military ADD CONSTRAINT employee_military_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_military ADD CONSTRAINT employee_military_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employee_military ADD CONSTRAINT employee_military_fk_attachment FOREIGN KEY (file_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE UNIQUE INDEX employee_military_unique_employee ON public.employee_military USING btree (employee_id)",

            <<<'SQL'
                CREATE TABLE public.employee_consents (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    type character varying(32) NOT NULL,
                    signed_at date NOT NULL,
                    expires_at date,
                    revoked_at date,
                    file_attachment_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_consents_type_check CHECK (type IN ('personal_data','medical','military'))
                )
            SQL,
            "CREATE SEQUENCE public.employee_consents_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_consents_id_seq OWNED BY public.employee_consents.id",
            "ALTER TABLE ONLY public.employee_consents ALTER COLUMN id SET DEFAULT nextval('public.employee_consents_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_consents ADD CONSTRAINT employee_consents_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_consents ADD CONSTRAINT employee_consents_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employee_consents ADD CONSTRAINT employee_consents_fk_attachment FOREIGN KEY (file_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employee_consents_index_employee ON public.employee_consents USING btree (employee_id)",

            <<<'SQL'
                CREATE TABLE public.employee_contacts (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    type character varying(16) NOT NULL,
                    name character varying(255) NOT NULL,
                    relation character varying(128),
                    phone character varying(32) NOT NULL,
                    email character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_contacts_type_check CHECK (type IN ('emergency','family'))
                )
            SQL,
            "CREATE SEQUENCE public.employee_contacts_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_contacts_id_seq OWNED BY public.employee_contacts.id",
            "ALTER TABLE ONLY public.employee_contacts ALTER COLUMN id SET DEFAULT nextval('public.employee_contacts_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_contacts ADD CONSTRAINT employee_contacts_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_contacts ADD CONSTRAINT employee_contacts_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "CREATE INDEX employee_contacts_index_employee ON public.employee_contacts USING btree (employee_id)",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.employee_contacts CASCADE',
            'DROP TABLE IF EXISTS public.employee_consents CASCADE',
            'DROP TABLE IF EXISTS public.employee_military CASCADE',
            'DROP TABLE IF EXISTS public.employee_certifications CASCADE',
            'DROP TABLE IF EXISTS public.employee_education CASCADE',
            'DROP SEQUENCE IF EXISTS public.employee_contacts_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_consents_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_military_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_certifications_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_education_id_seq',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
