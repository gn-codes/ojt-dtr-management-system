-- OJT DTR Management System: SYNTHETIC test data (fake names, fake numbers).
-- Import AFTER schema.sql. All demo accounts use the password: Demo@12345
-- Exception: 'newuser' must change the password at first sign-in.
USE `ojt_dtr_system`;

INSERT INTO users (id, username, full_name, role, password_hash, must_change_password, is_active, created_at, updated_at) VALUES
(1,'admin','Alex Admin','admin','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(2,'sup1','Sam Supervisor','supervisor','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(3,'sup2','Sofia Supervisor','supervisor','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(4,'stu1','Ana Student','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(5,'stu2','Ben Student','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(6,'stu3','Carla Student','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(7,'stu4','Dan Student','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(8,'stu5','Eve Student','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,1,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(9,'stu6','Ivan Inactive','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',0,0,'2026-11-01 08:00:00','2026-11-01 08:00:00'),
(10,'newuser','Nina Newuser','student','$2y$10$NzgnmMM/qm5nOHEqhJw9lOzBgDp2ZOQdGGIKN4YqsMB/JDHACXyFu',1,1,'2026-11-01 08:00:00','2026-11-01 08:00:00');

INSERT INTO student_profiles (user_id, student_no, course, host_company, supervisor_id, required_hours) VALUES
(4,'2026-0001','BS Information Technology','Sample Tech Co.',2,120.00),
(5,'2026-0002','BS Computer Science','Sample Tech Co.',2,40.00),
(6,'2026-0003','BS Information Systems','Demo Logistics Inc.',3,486.00),
(7,'2026-0004','BS Information Technology','Sample Tech Co.',2,NULL),
(8,'2026-0005','BS Computer Engineering','Demo Logistics Inc.',NULL,300.00),
(9,'2026-0006','BS Information Technology','Sample Tech Co.',2,200.00),
(10,'2026-0007','BS Information Systems','Demo Logistics Inc.',3,NULL);

INSERT INTO attendance (student_id, work_date, status, time_in, time_out, break_minutes, net_minutes, absence_reason, review_status, submitted_at, reviewed_by, reviewed_at, review_remarks, created_at, updated_at) VALUES
(4,'2026-11-02','present','08:00','17:00',60,480,NULL,'approved','2026-11-02 17:30:00',2,'2026-11-03 09:00:00',NULL,'2026-11-02 08:00:00','2026-11-02 08:00:00'),
(4,'2026-11-03','present','08:30','17:30',45,495,NULL,'approved','2026-11-03 17:30:00',2,'2026-11-04 09:00:00',NULL,'2026-11-03 08:00:00','2026-11-03 08:00:00'),
(4,'2026-11-04','present','08:00','17:00',60,480,NULL,'approved','2026-11-04 17:30:00',2,'2026-11-05 09:00:00',NULL,'2026-11-04 08:00:00','2026-11-04 08:00:00'),
(4,'2026-11-05','present','08:00','17:00',60,480,NULL,'approved','2026-11-05 17:30:00',2,'2026-11-06 09:00:00',NULL,'2026-11-05 08:00:00','2026-11-05 08:00:00'),
(4,'2026-11-06','present','08:30','17:30',45,495,NULL,'approved','2026-11-06 17:30:00',2,'2026-11-07 09:00:00',NULL,'2026-11-06 08:00:00','2026-11-06 08:00:00'),
(4,'2026-11-09','present','08:30','17:30',45,495,NULL,'approved','2026-11-09 17:30:00',2,'2026-11-10 09:00:00',NULL,'2026-11-09 08:00:00','2026-11-09 08:00:00'),
(4,'2026-11-10','present','08:00','17:00',60,480,NULL,'approved','2026-11-10 17:30:00',2,'2026-11-11 09:00:00',NULL,'2026-11-10 08:00:00','2026-11-10 08:00:00'),
(4,'2026-11-11','present','08:00','17:00',60,480,NULL,'approved','2026-11-11 17:30:00',2,'2026-11-12 09:00:00',NULL,'2026-11-11 08:00:00','2026-11-11 08:00:00'),
(4,'2026-11-12','present','08:30','17:30',45,495,NULL,'approved','2026-11-12 17:30:00',2,'2026-11-13 09:00:00',NULL,'2026-11-12 08:00:00','2026-11-12 08:00:00'),
(4,'2026-11-13','present','08:00','17:00',60,480,NULL,'approved','2026-11-13 17:30:00',2,'2026-11-14 09:00:00',NULL,'2026-11-13 08:00:00','2026-11-13 08:00:00'),
(4,'2026-11-16','present','08:00','17:00',60,480,NULL,'approved','2026-11-16 17:30:00',2,'2026-11-17 09:00:00',NULL,'2026-11-16 08:00:00','2026-11-16 08:00:00'),
(4,'2026-11-17','present','08:00','17:00',60,480,NULL,'approved','2026-11-17 17:30:00',2,'2026-11-18 09:00:00',NULL,'2026-11-17 08:00:00','2026-11-17 08:00:00'),
(4,'2026-11-18','present','08:30','17:30',45,495,NULL,'approved','2026-11-18 17:30:00',2,'2026-11-19 09:00:00',NULL,'2026-11-18 08:00:00','2026-11-18 08:00:00'),
(4,'2026-11-19','present','08:00','17:00',60,480,NULL,'approved','2026-11-19 17:30:00',2,'2026-11-20 09:00:00',NULL,'2026-11-19 08:00:00','2026-11-19 08:00:00'),
(4,'2026-11-20','present','08:00','17:00',60,480,NULL,'approved','2026-11-20 17:30:00',2,'2026-11-21 09:00:00',NULL,'2026-11-20 08:00:00','2026-11-20 08:00:00'),
(4,'2026-11-23','present','08:00','17:00',60,480,NULL,'approved','2026-11-23 17:30:00',2,'2026-11-24 09:00:00',NULL,'2026-11-23 08:00:00','2026-11-23 08:00:00'),
(4,'2026-11-24','present','08:30','17:30',45,495,NULL,'approved','2026-11-24 17:30:00',2,'2026-11-25 09:00:00',NULL,'2026-11-24 08:00:00','2026-11-24 08:00:00'),
(4,'2026-11-25','present','08:00','17:00',60,480,NULL,'approved','2026-11-25 17:30:00',2,'2026-11-26 09:00:00',NULL,'2026-11-25 08:00:00','2026-11-25 08:00:00'),
(4,'2026-11-26','present','08:00','17:00',60,480,NULL,'approved','2026-11-26 17:30:00',2,'2026-11-27 09:00:00',NULL,'2026-11-26 08:00:00','2026-11-26 08:00:00'),
(4,'2026-11-27','present','08:30','17:30',45,495,NULL,'approved','2026-11-27 17:30:00',2,'2026-11-28 09:00:00',NULL,'2026-11-27 08:00:00','2026-11-27 08:00:00'),
(4,'2026-11-30','absent',NULL,NULL,0,0,'Bonifacio Day (holiday)','approved','2026-11-30 08:00:00',2,'2026-12-01 09:00:00',NULL,'2026-11-30 08:00:00','2026-11-30 08:00:00'),
(4,'2026-12-01','present','08:00','17:00',60,480,NULL,'approved','2026-12-01 17:30:00',2,'2026-12-02 09:00:00',NULL,'2026-12-01 08:00:00','2026-12-01 08:00:00'),
(4,'2026-12-02','present','08:00','17:00',60,480,NULL,'submitted','2026-12-02 17:30:00',NULL,NULL,NULL,'2026-12-02 08:00:00','2026-12-02 08:00:00'),
(4,'2026-12-03','present','08:00','16:00',60,420,NULL,'returned','2026-12-03 17:30:00',2,'2026-12-04 09:00:00','Time out looks wrong. Please check the logbook and resubmit.','2026-12-03 08:00:00','2026-12-03 08:00:00'),
(4,'2026-12-04','present','08:30','17:30',60,480,NULL,'draft',NULL,NULL,NULL,NULL,'2026-12-04 08:00:00','2026-12-04 08:00:00'),
(5,'2026-11-16','present','08:00','17:00',60,480,NULL,'approved','2026-11-16 17:30:00',2,'2026-11-17 09:00:00',NULL,'2026-11-16 08:00:00','2026-11-16 08:00:00'),
(5,'2026-11-17','present','08:00','17:00',60,480,NULL,'approved','2026-11-17 17:30:00',2,'2026-11-18 09:00:00',NULL,'2026-11-17 08:00:00','2026-11-17 08:00:00'),
(5,'2026-11-18','present','08:00','17:00',60,480,NULL,'approved','2026-11-18 17:30:00',2,'2026-11-19 09:00:00',NULL,'2026-11-18 08:00:00','2026-11-18 08:00:00'),
(5,'2026-11-19','present','08:00','17:00',60,480,NULL,'approved','2026-11-19 17:30:00',2,'2026-11-20 09:00:00',NULL,'2026-11-19 08:00:00','2026-11-19 08:00:00'),
(5,'2026-11-20','present','08:00','17:00',60,480,NULL,'approved','2026-11-20 17:30:00',2,'2026-11-21 09:00:00',NULL,'2026-11-20 08:00:00','2026-11-20 08:00:00'),
(5,'2026-11-23','present','08:00','17:00',60,480,NULL,'approved','2026-11-23 17:30:00',2,'2026-11-24 09:00:00',NULL,'2026-11-23 08:00:00','2026-11-23 08:00:00'),
(6,'2026-12-01','present','09:00','18:00',60,480,NULL,'approved','2026-12-01 17:30:00',3,'2026-12-02 09:00:00',NULL,'2026-12-01 08:00:00','2026-12-01 08:00:00'),
(6,'2026-12-02','present','09:00','18:00',60,480,NULL,'approved','2026-12-02 17:30:00',3,'2026-12-03 09:00:00',NULL,'2026-12-02 08:00:00','2026-12-02 08:00:00'),
(6,'2026-12-03','present','09:00','18:00',60,480,NULL,'approved','2026-12-03 17:30:00',3,'2026-12-04 09:00:00',NULL,'2026-12-03 08:00:00','2026-12-03 08:00:00'),
(6,'2026-12-04','present','09:00','18:00',60,480,NULL,'approved','2026-12-04 17:30:00',3,'2026-12-05 09:00:00',NULL,'2026-12-04 08:00:00','2026-12-04 08:00:00'),
(6,'2026-12-05','present','09:00','13:00',0,240,NULL,'submitted','2026-12-05 17:30:00',NULL,NULL,NULL,'2026-12-05 08:00:00','2026-12-05 08:00:00'),
(8,'2026-12-04','present','08:00','17:00',60,480,NULL,'draft',NULL,NULL,NULL,NULL,'2026-12-04 08:00:00','2026-12-04 08:00:00');

INSERT INTO notes (student_id, note_date, content, created_at, updated_at) VALUES
(4,'2026-11-03','Orientation with the IT team. Set up my workstation.','2026-11-03 16:00:00','2026-11-03 16:00:00'),
(4,'2026-11-03','Read the onboarding documents and the coding standards.','2026-11-03 16:00:00','2026-11-03 16:00:00'),
(4,'2026-11-10','Fixed three bugs in the sample inventory module.','2026-11-10 16:00:00','2026-11-10 16:00:00'),
(4,'2026-12-01','Prepared test cases for the login form.','2026-12-01 16:00:00','2026-12-01 16:00:00'),
(5,'2026-11-16','Shadowed the support desk for the day.','2026-11-16 16:00:00','2026-11-16 16:00:00'),
(6,'2026-12-02','Sorted delivery records and updated the tracking sheet.','2026-12-02 16:00:00','2026-12-02 16:00:00');

INSERT INTO notifications (user_id, type, message, link, is_read, created_at) VALUES
(2,'submitted','Ana Student submitted attendance for Dec 2, 2026.','review.php?id=23',0,'2026-12-05 09:00:00'),
(4,'returned','Your attendance for Dec 3, 2026 was returned by Sam Supervisor.','day.php?date=2026-12-03',0,'2026-12-05 09:00:00'),
(3,'submitted','Carla Student submitted attendance for Dec 5, 2026.','review.php?id=36',0,'2026-12-05 09:00:00');
