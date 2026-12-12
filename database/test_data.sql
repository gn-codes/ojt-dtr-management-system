-- OJT DTR Management System: SYNTHETIC demo data (fake names only). Import AFTER schema.sql.
-- Accounts: admin, sup1, stu1. Password for all: Demo@12345
USE `ojt_dtr_system`;

INSERT INTO users (id, username, full_name, role, password_hash, must_change_password, is_active, last_login_at, created_at, updated_at) VALUES
(1,'admin','Alex Admin','admin','$2y$10$sjmEizBP.wSSJ.09cMoXYuikclvrcg/pyRxSOsos.yNN5kL/Eb5zW',0,1,'2026-12-06 08:15:00','2026-11-02 08:00:00','2026-11-02 08:00:00'),
(2,'sup1','Sam Supervisor','supervisor','$2y$10$sjmEizBP.wSSJ.09cMoXYuikclvrcg/pyRxSOsos.yNN5kL/Eb5zW',0,1,'2026-12-05 08:40:00','2026-11-02 08:00:00','2026-11-02 08:00:00'),
(3,'stu1','Ana Student','student','$2y$10$sjmEizBP.wSSJ.09cMoXYuikclvrcg/pyRxSOsos.yNN5kL/Eb5zW',0,1,'2026-12-06 09:00:00','2026-11-02 08:00:00','2026-11-02 08:00:00');

INSERT INTO student_profiles (user_id, student_no, course, host_company, supervisor_id, required_hours) VALUES
(3,'2026-0001','BS Information Technology','Sample Tech Co.',2,'200.00');

INSERT INTO attendance (student_id, work_date, status, time_in, time_out, break_minutes, net_minutes, absence_reason, review_status, submitted_at, reviewed_by, reviewed_at, review_remarks, created_at, updated_at) VALUES
(3,'2026-11-09','present','08:00','17:00',60,480,NULL,'approved','2026-11-09 17:30:00',2,'2026-11-10 09:10:00',NULL,'2026-11-09 08:00:00','2026-11-09 08:00:00'),
(3,'2026-11-10','present','08:30','17:30',45,495,NULL,'approved','2026-11-10 17:30:00',2,'2026-11-11 09:10:00',NULL,'2026-11-10 08:00:00','2026-11-10 08:00:00'),
(3,'2026-11-11','present','09:00','18:00',60,480,NULL,'approved','2026-11-11 17:30:00',2,'2026-11-12 09:10:00',NULL,'2026-11-11 08:00:00','2026-11-11 08:00:00'),
(3,'2026-11-12','present','07:30','16:30',60,480,NULL,'approved','2026-11-12 17:30:00',2,'2026-11-13 09:10:00',NULL,'2026-11-12 08:00:00','2026-11-12 08:00:00'),
(3,'2026-11-13','present','08:00','16:00',30,450,NULL,'approved','2026-11-13 17:30:00',2,'2026-11-14 09:10:00',NULL,'2026-11-13 08:00:00','2026-11-13 08:00:00'),
(3,'2026-11-16','present','09:00','18:00',60,480,NULL,'approved','2026-11-16 17:30:00',2,'2026-11-17 09:10:00',NULL,'2026-11-16 08:00:00','2026-11-16 08:00:00'),
(3,'2026-11-17','present','07:30','16:30',60,480,NULL,'approved','2026-11-17 17:30:00',2,'2026-11-18 09:10:00',NULL,'2026-11-17 08:00:00','2026-11-17 08:00:00'),
(3,'2026-11-18','present','08:00','16:00',30,450,NULL,'approved','2026-11-18 17:30:00',2,'2026-11-19 09:10:00',NULL,'2026-11-18 08:00:00','2026-11-18 08:00:00'),
(3,'2026-11-19','present','08:00','17:00',60,480,NULL,'approved','2026-11-19 17:30:00',2,'2026-11-20 09:10:00',NULL,'2026-11-19 08:00:00','2026-11-19 08:00:00'),
(3,'2026-11-20','present','08:30','17:30',45,495,NULL,'approved','2026-11-20 17:30:00',2,'2026-11-21 09:10:00',NULL,'2026-11-20 08:00:00','2026-11-20 08:00:00'),
(3,'2026-11-23','present','08:00','16:00',30,450,NULL,'approved','2026-11-23 17:30:00',2,'2026-11-24 09:10:00',NULL,'2026-11-23 08:00:00','2026-11-23 08:00:00'),
(3,'2026-11-24','present','08:00','17:00',60,480,NULL,'approved','2026-11-24 17:30:00',2,'2026-11-25 09:10:00',NULL,'2026-11-24 08:00:00','2026-11-24 08:00:00'),
(3,'2026-11-25','present','08:30','17:30',45,495,NULL,'approved','2026-11-25 17:30:00',2,'2026-11-26 09:10:00',NULL,'2026-11-25 08:00:00','2026-11-25 08:00:00'),
(3,'2026-11-26','present','09:00','18:00',60,480,NULL,'approved','2026-11-26 17:30:00',2,'2026-11-27 09:10:00',NULL,'2026-11-26 08:00:00','2026-11-26 08:00:00'),
(3,'2026-11-27','absent',NULL,NULL,0,0,'Medical check-up','submitted','2026-11-27 17:30:00',NULL,NULL,NULL,'2026-11-27 08:00:00','2026-11-27 08:00:00'),
(3,'2026-11-28','present','08:00','16:00',30,450,NULL,'approved','2026-11-28 17:30:00',2,'2026-11-29 09:10:00',NULL,'2026-11-28 08:00:00','2026-11-28 08:00:00'),
(3,'2026-11-30','absent',NULL,NULL,0,0,'Bonifacio Day (holiday)','approved','2026-11-30 17:30:00',2,'2026-12-01 09:10:00',NULL,'2026-11-30 08:00:00','2026-11-30 08:00:00'),
(3,'2026-12-01','present','09:00','18:00',60,480,NULL,'approved','2026-12-01 17:30:00',2,'2026-12-02 09:10:00',NULL,'2026-12-01 08:00:00','2026-12-01 08:00:00'),
(3,'2026-12-02','present','07:30','16:30',60,480,NULL,'approved','2026-12-02 17:30:00',2,'2026-12-03 09:10:00',NULL,'2026-12-02 08:00:00','2026-12-02 08:00:00'),
(3,'2026-12-03','present','08:00','16:00',30,450,NULL,'submitted','2026-12-03 17:30:00',NULL,NULL,NULL,'2026-12-03 08:00:00','2026-12-03 08:00:00'),
(3,'2026-12-04','present','08:00','17:00',60,480,NULL,'returned','2026-12-04 17:30:00',2,'2026-12-05 09:10:00','Time out looks wrong. Please check your logbook and resubmit.','2026-12-04 08:00:00','2026-12-04 08:00:00'),
(3,'2026-12-07','present','07:30','16:30',60,480,NULL,'draft',NULL,NULL,NULL,NULL,'2026-12-07 08:00:00','2026-12-07 08:00:00');

INSERT INTO notes (student_id, note_date, content, created_at, updated_at) VALUES
(3,'2026-11-09','Orientation with the IT team. Set up my workstation.','2026-11-09 16:30:00','2026-11-09 16:30:00'),
(3,'2026-11-09','Read the onboarding documents and coding standards.','2026-11-09 16:30:00','2026-11-09 16:30:00'),
(3,'2026-11-12','Fixed three bugs in the sample inventory module.','2026-11-12 16:30:00','2026-11-12 16:30:00'),
(3,'2026-11-18','Wrote unit tests for the report page.','2026-11-18 16:30:00','2026-11-18 16:30:00'),
(3,'2026-11-24','Helped migrate the old customer table to the new schema.','2026-11-24 16:30:00','2026-11-24 16:30:00'),
(3,'2026-12-01','Prepared test cases for the login form.','2026-12-01 16:30:00','2026-12-01 16:30:00'),
(3,'2026-12-02','Reviewed pull requests with my mentor.','2026-12-02 16:30:00','2026-12-02 16:30:00'),
(3,'2026-12-02','Documented the setup steps for new interns.','2026-12-02 16:30:00','2026-12-02 16:30:00');

INSERT INTO notifications (user_id, type, message, link, is_read, created_at) VALUES
(2,'absence_submitted','Ana Student submitted an absence for Nov 27, 2026.','review.php?id=15',0,'2026-11-27 17:40:00'),
(2,'submitted','Ana Student submitted attendance for Dec 3, 2026.','review.php?id=20',0,'2026-12-03 17:40:00'),
(3,'returned','Your attendance for Dec 4, 2026 was returned by Sam Supervisor.','day.php?date=2026-12-04',0,'2026-12-05 09:10:00'),
(3,'approved','Your attendance for Dec 2, 2026 was approved by Sam Supervisor.','day.php?date=2026-12-02',1,'2026-12-03 09:10:00'),
(3,'approved','Your absence for Nov 30, 2026 was approved by Sam Supervisor.','day.php?date=2026-11-30',1,'2026-12-01 09:10:00');

INSERT INTO activity_logs (user_id, action, details, ip_address, created_at) VALUES
(1,'login','Signed in','127.0.0.1','2026-12-06 08:15:00'),
(2,'login','Signed in','127.0.0.1','2026-12-05 08:40:00'),
(3,'login','Signed in','127.0.0.1','2026-12-06 09:00:00'),
(2,'attendance_approved','Entry #19 (2026-12-02) for student #3','127.0.0.1','2026-12-03 09:10:00'),
(2,'attendance_returned','Entry #21 (2026-12-04) for student #3','127.0.0.1','2026-12-05 09:10:00'),
(3,'attendance_submitted','Present entry for 2026-12-03','127.0.0.1','2026-12-03 17:30:00'),
(1,'account_created','Created student account \'stu1\' (#3)','127.0.0.1','2026-11-02 08:30:00'),
(1,'report_exported','CSV export; from=2026-11-01 to=2026-11-30 student=all supervisor=all type=all','127.0.0.1','2026-12-04 15:30:00');
