# Static public IPv4 address for production EC2
resource "aws_eip" "production" {
  domain = "vpc"

  tags = {
    Name        = "${var.project_name}-production-eip"
    Project     = var.project_name
    Environment = "production"
  }
}

# Associate the Elastic IP with the existing ARM64 production instance
resource "aws_eip_association" "production" {
  allocation_id = aws_eip.production.id
  instance_id   = aws_instance.production_arm64.id

  depends_on = [aws_internet_gateway.main]
}